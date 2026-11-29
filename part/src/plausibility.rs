//! What a session of one character can and cannot hold (docs/ROWS.md, "Plausibility flags").
//!
//! The decoder feeds every line of a session to [`Plausibility`], which keeps the few figures each rule needs and
//! names the rules the session breaks when it ends. A flagged session is stored and never counted. Every margin is
//! far above what the game allows, so a legitimate recording never trips one.

use crate::decode::{field, level, num, round_s};
use std::collections::{BTreeMap, BTreeSet};

const XP_TO_NEXT_LEVEL: [i64; 59] = [
    400, 900, 1400, 2100, 2800, 3600, 4500, 5400, 6500, 7600, 8800, 10100, 11400, 12900, 14400,
    16000, 17700, 19400, 21300, 23200, 25200, 27300, 29400, 31700, 34000, 36400, 38900, 41400,
    44300, 47400, 50800, 54500, 58600, 62800, 67100, 71600, 76100, 80800, 85700, 90700, 95800,
    101000, 106300, 111800, 117500, 123200, 129100, 135100, 141200, 147500, 153900, 160400, 167100,
    173900, 180800, 187900, 195000, 202300, 209800,
];

const DEFAULT_CAP: i64 = 60;
const XP_LEVEL_UNKNOWN_MAX: i64 = 500_000;
const CAP_GRACE_MS: i64 = 5_000;
const MODES: [&str; 5] = ["f", "w", "m", "s", "a"];
const MONEY_MAX: i64 = 100_000_000_000;
const MONEY_FLOW_MAX: i64 = 50_000_000_000;
const MAX_FLIGHT_MS: i64 = 3_600_000;
const HIT_MAX: i64 = 5_000_000;
const METER_MAX: i64 = 50_000_000;
const METER_FIGHT_RATE: f64 = 100_000.0;
const METER_SESSION_RATE: i64 = 50_000;
const ERA_START_S: i64 = 1_566_691_200;
const NPC_LEVEL_MAX: i64 = 100;
const ITEM_LEVEL_MAX: i64 = 1000;
const SELL_PRICE_MAX: i64 = 1_000_000_000;
const QUALITY_MAX: i64 = 7;
const SLACK_MS: i64 = 60_000;
const SLACK_S: f64 = 120.0;

/// The figures of the finished session that the decoder keeps for itself.
pub struct Totals {
    pub played_ms: i64,
    pub backsteps: usize,
    pub ruleset_changed: bool,
    pub kills: i64,
    pub deaths: i64,
    pub quests: i64,
    pub earned: i64,
    pub spent: i64,
    pub money_start: Option<i64>,
}

#[derive(Default)]
pub struct Plausibility {
    started: bool,
    level: i64,
    level_start: i64,
    cap: Option<i64>,
    cap_reached: Option<i64>,
    levels_gained: i64,
    full_levels_min_ms: i64,
    level_skip: bool,
    level_xp: BTreeMap<i64, i64>,
    xp_bad: bool,
    boss_kills: i64,
    move_bad: bool,
    move_seconds: f64,
    move_yards: i64,
    move_jumps: i64,
    flight_from: Option<i64>,
    flights: i64,
    casts: i64,
    spell_casts: BTreeMap<i64, i64>,
    cast_ms: i64,
    channel_ms: i64,
    meter_bad: bool,
    meter_sums: [i64; 4],
    max_fight_s: f64,
    death_bad: bool,
    money_bad: bool,
    camp_bad: bool,
    abandoned: i64,
    emotes: i64,
    loot_opens: i64,
    gathers: i64,
    crafts: i64,
    sightings: BTreeSet<i64>,
    activity_bad: bool,
    played_bad: bool,
    played_last: Option<(i64, i64)>,
}

fn seconds(f: &[&str], i: usize) -> Option<f64> {
    field(f, i)
        .trim()
        .parse::<f64>()
        .ok()
        .filter(|s| s.is_finite())
}

fn millis(s: f64) -> i64 {
    (s * 1000.0).round() as i64
}

fn meter_slot(meter: &str) -> Option<usize> {
    ["d", "h", "t", "a"].iter().position(|m| *m == meter)
}

impl Plausibility {
    /// One line of the session, in time order. Lines before the first `S` count only when they define an item.
    pub fn on_line(&mut self, t: i64, code: &str, f: &[&str]) {
        match code {
            "II" => return self.on_item_info(f),
            "IQ" => return self.on_item_quality(f),
            "S" => return self.on_start(f),
            _ if !self.started => return,
            _ => {}
        }
        match code {
            "L" => self.on_level(t, f),
            "X" => self.on_xp(t, f),
            "B" => self.boss_kills += 1,
            "W" => self.on_move(f),
            "T" => self.on_flight(t, f),
            "C" => self.on_cast(f),
            "CH" => self.on_channel(f),
            "DM" => self.on_meter(f),
            "DS" => self.on_top_spell(f),
            "DR" => self.on_hit(f),
            "M" => self.on_balance(num(f, 2)),
            "ST" => self.on_balance(num(f, 1)),
            "Q" if field(f, 0) == "3" => self.abandoned += 1,
            "EM" => self.emotes += 1,
            "LO" => {
                self.loot_opens += 1;
                self.gathers += i64::from(field(f, 0) == "g");
            }
            "CR" => self.crafts += 1,
            "NS" => self.on_sighting(f),
            "TP" => self.on_played(t, f),
            _ => {}
        }
    }

    /// Whether an aura of the campsite lasted longer than the session or than the time between its lines.
    pub fn camp_time(&mut self, impossible: bool) {
        self.camp_bad |= impossible;
    }

    fn on_start(&mut self, f: &[&str]) {
        if self.started {
            return;
        }
        self.started = true;
        self.level = level(f, 3).unwrap_or(0);
        self.level_start = self.level;
        self.cap = num(f, 13).filter(|c| *c > 0);
        self.on_balance(num(f, 12));
    }

    fn cap(&self) -> i64 {
        self.cap.map_or(DEFAULT_CAP, |c| c.min(DEFAULT_CAP))
    }

    fn on_level(&mut self, t: i64, f: &[&str]) {
        let Some(l) = level(f, 0) else {
            return;
        };
        if self.level > 0 {
            if l > self.level {
                for reached in (self.level + 1)..=l {
                    self.levels_gained += 1;
                    if self.levels_gained >= 2 {
                        self.full_levels_min_ms = self
                            .full_levels_min_ms
                            .saturating_add(min_level_ms(reached));
                    }
                }
            }
            self.level_skip |= l > self.level + 1 || l < self.level;
        }
        self.level_skip |= l > self.cap();
        if l >= self.cap() && self.level < self.cap() {
            self.cap_reached = Some(t);
        }
        self.level = l;
    }

    fn on_xp(&mut self, t: i64, f: &[&str]) {
        let amount = num(f, 0).unwrap_or(0);
        self.xp_bad |= amount < 0;
        let at_cap = self.level >= self.cap();
        let fresh = self
            .cap_reached
            .is_some_and(|reached| t - reached <= CAP_GRACE_MS);
        self.xp_bad |= at_cap && amount > 0 && !fresh;
        *self.level_xp.entry(self.level).or_default() += amount;
    }

    fn xp_over_level(&self) -> bool {
        self.xp_bad
            || self
                .level_xp
                .iter()
                .any(|(l, x)| match usize::try_from(*l - 1) {
                    Ok(i) if i < XP_TO_NEXT_LEVEL.len() => *x > XP_TO_NEXT_LEVEL[i] * 3 / 2,
                    Ok(_) => *l < self.cap() && *x > XP_LEVEL_UNKNOWN_MAX,
                    Err(_) => false,
                })
    }

    fn on_move(&mut self, f: &[&str]) {
        let mode = field(f, 0);
        let (yards, secs, jumps) = (num(f, 1), seconds(f, 2), num(f, 3));
        self.move_bad |= !mode.is_empty() && !MODES.contains(&mode);
        self.move_bad |= yards.is_some_and(|v| v < 0)
            || secs.is_some_and(|v| v < 0.0)
            || jumps.is_some_and(|v| v < 0);
        self.move_yards = self.move_yards.saturating_add(yards.unwrap_or(0).max(0));
        self.move_jumps = self.move_jumps.saturating_add(jumps.unwrap_or(0).max(0));
        let Some(s) = secs.map(|v| v.max(0.0)) else {
            return;
        };
        self.move_seconds += s;
        let ceiling = match mode {
            "w" => Some(s * 12.0 + 25.0),
            "s" => Some(s * 25.0 + 30.0),
            "f" | "m" => Some(s * 35.0 + 50.0),
            "a" => Some(s * 60.0 + 100.0),
            _ => None,
        };
        self.move_bad |= matches!((yards, ceiling), (Some(y), Some(c)) if y > c as i64);
        self.move_bad |= jumps.is_some_and(|j| j > (s * 15.0 + 100.0) as i64);
    }

    fn on_flight(&mut self, t: i64, f: &[&str]) {
        match field(f, 0) {
            "1" => self.flight_from = Some(t),
            "0" => {
                let Some(from) = self.flight_from.take() else {
                    return;
                };
                self.flights += 1;
                let ms = t - from;
                self.move_bad |= !(0..=MAX_FLIGHT_MS).contains(&ms);
                self.move_bad |=
                    seconds(f, 4).is_some_and(|s| s < 0.0 || millis(s) > MAX_FLIGHT_MS);
            }
            _ => {}
        }
    }

    fn movement_impossible(&self, played_s: i64) -> bool {
        self.move_bad
            || self.move_seconds > played_s as f64 + SLACK_S
            || self.move_yards > played_s.saturating_mul(40).saturating_add(500)
            || self.move_jumps > played_s.saturating_mul(10).saturating_add(200)
            || self.flights > 10 + played_s / 15
    }

    fn on_cast(&mut self, f: &[&str]) {
        let Some(spell) = num(f, 0) else { return };
        self.casts = self.casts.saturating_add(1);
        *self.spell_casts.entry(spell).or_default() += 1;
        self.cast_ms = self
            .cast_ms
            .saturating_add(seconds(f, 1).map_or(0, |s| millis(s.max(0.0))));
    }

    fn on_channel(&mut self, f: &[&str]) {
        self.channel_ms = self
            .channel_ms
            .saturating_add(seconds(f, 1).map_or(0, |s| millis(s.max(0.0))));
    }

    fn casts_rate(&self, played_s: i64, played_ms: i64) -> bool {
        let most = self.spell_casts.values().copied().max().unwrap_or(0);
        self.casts > 200 + played_s.saturating_mul(6)
            || most > 100 + played_s.saturating_mul(2)
            || self.cast_ms > played_ms + SLACK_MS
            || self.channel_ms > played_ms + SLACK_MS
    }

    fn on_meter(&mut self, f: &[&str]) {
        let meter = field(f, 0);
        let Some(total) = num(f, 1) else { return };
        let fight_s = seconds(f, 3).unwrap_or(0.0);
        self.max_fight_s = self.max_fight_s.max(fight_s);
        self.meter_bad |= total < 0;
        match meter {
            "d" | "h" | "t" | "a" => {
                let rate = (fight_s.max(1.0) * METER_FIGHT_RATE) as i64 + 500_000;
                self.meter_bad |= total > METER_MAX || total > rate;
                if let Some(slot) = meter_slot(meter) {
                    self.meter_sums[slot] = self.meter_sums[slot].saturating_add(total.max(0));
                }
            }
            "i" | "x" => self.meter_bad |= total > 500 + (fight_s.max(0.0) * 5.0) as i64,
            _ => {}
        }
    }

    fn on_top_spell(&mut self, f: &[&str]) {
        self.meter_bad |= num(f, 2).is_some_and(|a| a > METER_MAX);
    }

    fn meter_impossible(&self, played_s: i64) -> bool {
        let cap = played_s
            .saturating_mul(METER_SESSION_RATE)
            .saturating_add(1_000_000);
        self.meter_bad
            || self.max_fight_s > played_s as f64 + SLACK_S
            || self.meter_sums.iter().any(|s| *s > cap)
    }

    fn on_hit(&mut self, f: &[&str]) {
        let (amount, overkill) = (num(f, 1), num(f, 5));
        self.death_bad |= amount.is_some_and(|a| !(0..=HIT_MAX).contains(&a));
        self.death_bad |= overkill.is_some_and(|o| !(-1..=HIT_MAX).contains(&o));
    }

    fn on_balance(&mut self, balance: Option<i64>) {
        self.money_bad |= balance.is_some_and(|b| !(0..=MONEY_MAX).contains(&b));
    }

    fn on_sighting(&mut self, f: &[&str]) {
        if let Some(npc) = num(f, 0) {
            self.sightings.insert(npc);
        }
        let hidden_or_real = |l: i64| l == -1 || (1..=NPC_LEVEL_MAX).contains(&l);
        self.activity_bad |= num(f, 1).is_some_and(|l| !hidden_or_real(l));
    }

    fn on_item_quality(&mut self, f: &[&str]) {
        self.activity_bad |= num(f, 1).is_some_and(|q| !(0..=QUALITY_MAX).contains(&q));
    }

    fn on_item_info(&mut self, f: &[&str]) {
        self.activity_bad |= num(f, 4).is_some_and(|l| !(0..=ITEM_LEVEL_MAX).contains(&l));
        self.activity_bad |= num(f, 6).is_some_and(|p| !(0..=SELL_PRICE_MAX).contains(&p));
    }

    fn activity_rate(&self, played_s: i64, quests: i64) -> bool {
        let rate = |per: i64| played_s.saturating_mul(per);
        self.activity_bad
            || quests > 100 + played_s / 5
            || self.abandoned > 100 + played_s / 2
            || self.emotes > 200 + rate(3)
            || self.loot_opens > 300 + rate(2)
            || self.gathers > 100 + played_s / 2
            || self.crafts > 200 + rate(2)
            || self.sightings.len() as i64 > 500 + rate(2)
    }

    fn on_played(&mut self, t: i64, f: &[&str]) {
        let (Some(total), level) = (num(f, 0), num(f, 1)) else {
            return;
        };
        let max_total = (t / 1000 - ERA_START_S).max(0);
        self.played_bad |= !(0..=max_total).contains(&total);
        self.played_bad |= level.is_some_and(|l| !(0..=total.saturating_add(60)).contains(&l));
        if let Some((at, prev)) = self.played_last {
            self.played_bad |= total < prev - 60;
            self.played_bad |= total - prev > (t - at) / 1000 + 300;
        }
        self.played_last = Some((t, total));
    }

    fn money_impossible(&self, totals: &Totals) -> bool {
        let start = totals.money_start;
        self.money_bad
            || start.is_some_and(|m| !(0..=MONEY_MAX).contains(&m))
            || totals.earned > MONEY_FLOW_MAX
            || totals.spent > MONEY_FLOW_MAX
    }

    /// The names of the rules the finished session breaks.
    pub fn finish(&self, totals: &Totals) -> Vec<&'static str> {
        let played_ms = totals.played_ms;
        let played_s = round_s(played_ms);
        let start_too_high = self.level_start > self.cap();
        let too_fast = (self.levels_gained > 0 && played_ms / self.levels_gained < 20_000)
            || (self.levels_gained >= 2 && played_ms < self.full_levels_min_ms);
        let rules = [
            ("time_order", totals.backsteps > 0),
            ("session_over_24h", played_ms > 86_400_000),
            ("xp_over_level", self.xp_over_level()),
            ("level_skip", self.level_skip || start_too_high),
            ("levels_too_fast", too_fast),
            ("ruleset_changed", totals.ruleset_changed),
            ("kills_rate", totals.kills > 500 + played_s),
            ("bosses_rate", self.boss_kills > 20 + played_s / 30),
            ("movement_impossible", self.movement_impossible(played_s)),
            ("casts_rate", self.casts_rate(played_s, played_ms)),
            ("meter_impossible", self.meter_impossible(played_s)),
            (
                "death_impossible",
                self.death_bad || totals.deaths > 50 + played_s / 10,
            ),
            ("camp_time_impossible", self.camp_bad),
            ("money_impossible", self.money_impossible(totals)),
            ("activity_rate", self.activity_rate(played_s, totals.quests)),
            ("played_time_impossible", self.played_bad),
        ];
        rules
            .into_iter()
            .filter_map(|(name, broken)| broken.then_some(name))
            .collect()
    }
}

fn min_level_ms(reached: i64) -> i64 {
    match reached {
        ..=5 => 15_000,
        6..=10 => 30_000,
        11..=20 => 90_000,
        21..=30 => 180_000,
        31..=40 => 300_000,
        _ => 450_000,
    }
}
