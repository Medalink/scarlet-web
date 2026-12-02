//! Boss kills and wipes of one session: the per-kill list that `boss_kills` and the bosses of a dungeon run both read,
//! the wipes of `boss_wipes`, and the boss creatures a corpse's loot is credited to (docs/ROWS.md).
//!
//! A kill is a `B` line, or a won `E` end that no `B` of its encounter stands beside. Scarlet's own addon writes both
//! lines for one kill and another recorder's backport only the `B`, so each kill is in the list once whichever
//! lines came.

use crate::decode::{field, num, prefix};
use crate::dungeons_ref::{boss_npc_to_encounter, encounter_has_npc, encounter_name};
use crate::rows::Rows;
use std::collections::{BTreeMap, BTreeSet};

const SAME_KILL_MS: i64 = 5_000;
const WIPE_B_MS: i64 = 1_000;
const SAME_WIPE_MS: i64 = 1_000;
const CORPSE_MS: i64 = 10 * 60 * 1000;
const MAX_FIGHT_MS: i64 = 24 * 60 * 60 * 1000;
const NAME_CHARS: usize = 128;

fn encounter(f: &[&str], i: usize) -> Option<i64> {
    num(f, i).filter(|id| (1..=i64::from(i32::MAX)).contains(id))
}

fn fight_ms(f: &[&str], i: usize) -> Option<i64> {
    let secs = field(f, i).trim().parse::<f64>().ok()?;
    if !secs.is_finite() || secs <= 0.0 {
        return None;
    }
    let ms = (secs * 1000.0).round() as i64;
    (ms <= MAX_FIGHT_MS).then_some(ms)
}

fn units(f: &[&str], i: usize) -> Vec<(i64, f64)> {
    field(f, i)
        .split(',')
        .filter_map(|u| {
            let (id, pct) = u.split_once(':')?;
            let id = id.trim().parse::<i64>().ok().filter(|id| *id > 0)?;
            let pct = pct.trim().parse::<f64>().ok()?;
            (pct.is_finite() && (0.0..=100.0).contains(&pct)).then_some((id, pct))
        })
        .collect()
}

#[derive(Clone, Copy)]
pub(crate) struct Seen {
    pub at: i64,
    pub level: Option<i64>,
    pub zone_id: Option<i64>,
    pub run: Option<usize>,
}

struct Boss {
    seen: Seen,
    id: Option<i64>,
    name: String,
}

struct Start {
    at: i64,
    id: i64,
    name: String,
}

struct End {
    seen: Seen,
    id: i64,
    won: bool,
    ms: Option<i64>,
    hp_pct: Option<f64>,
}

pub(crate) struct Kill {
    seen: Seen,
    id: Option<i64>,
    name: String,
    duration_ms: Option<i64>,
    source: &'static str,
}

impl Kill {
    pub(crate) fn run(&self) -> Option<usize> {
        self.seen.run
    }

    pub(crate) fn id(&self) -> Option<i64> {
        self.id
    }

    pub(crate) fn boss(&self) -> (Option<i64>, String) {
        match self.id {
            Some(id) => (Some(id), String::new()),
            None => (None, self.name.clone()),
        }
    }

    pub(crate) fn write(&self, session: i64, instance_id: Option<i64>, w: &mut Rows) {
        let s = &self.seen;
        prefix(w, "boss_kills", session, s.at, s.level, s.zone_id);
        w.opt("encounter_id", self.id)
            .text("name", &self.name)
            .opt("instance_id", instance_id)
            .str("source", self.source)
            .opt("duration_ms", self.duration_ms);
        w.end();
    }
}

pub(crate) struct Wipe {
    seen: Seen,
    id: i64,
    name: String,
    duration_ms: Option<i64>,
    hp_pct: Option<f64>,
}

impl Wipe {
    pub(crate) fn run(&self) -> Option<usize> {
        self.seen.run
    }

    pub(crate) fn write(&self, session: i64, instance_id: Option<i64>, w: &mut Rows) {
        let s = &self.seen;
        prefix(w, "boss_wipes", session, s.at, s.level, s.zone_id);
        w.int("encounter_id", self.id)
            .text("name", &self.name)
            .opt("instance_id", instance_id)
            .opt("duration_ms", self.duration_ms)
            .opt_f64("hp_pct", self.hp_pct);
        w.end();
    }
}

pub(crate) struct Fights {
    pub kills: Vec<Kill>,
    pub wipes: Vec<Wipe>,
}

#[derive(Default)]
pub(crate) struct Bosses {
    bosses: Vec<Boss>,
    starts: Vec<Start>,
    ends: Vec<End>,
    npcs: BTreeMap<(i64, i64), i64>,
    killed: BTreeMap<(i64, i64), (i64, Option<usize>)>,
    looted: BTreeSet<(i64, String, i64)>,
}

impl Bosses {
    pub(crate) fn kill_id(&self, code: &str, at: i64, f: &[&str]) -> Option<i64> {
        if code == "B" {
            let id = encounter(f, 0)?;
            let lost = self
                .ends
                .iter()
                .any(|e| !e.won && e.id == id && (0..WIPE_B_MS).contains(&(at - e.seen.at)));
            return (!lost).then_some(id);
        }
        (field(f, 0) == "0" && field(f, 2) == "1")
            .then(|| encounter(f, 1))
            .flatten()
    }

    pub(crate) fn on_b(&mut self, seen: Seen, f: &[&str]) {
        self.bosses.push(Boss {
            seen,
            id: encounter(f, 0),
            name: field(f, 1).chars().take(NAME_CHARS).collect(),
        });
    }

    pub(crate) fn on_e(&mut self, seen: Seen, instance: Option<i64>, f: &[&str]) {
        match field(f, 0) {
            "1" => {
                if let Some(id) = encounter(f, 1) {
                    self.starts.push(Start {
                        at: seen.at,
                        id,
                        name: field(f, 4).chars().take(NAME_CHARS).collect(),
                    });
                }
            }
            "0" => self.on_end(seen, instance, f),
            _ => {}
        }
    }

    fn on_end(&mut self, seen: Seen, instance: Option<i64>, f: &[&str]) {
        let Some(id) = encounter(f, 1) else {
            return;
        };
        let listed = units(f, 4);
        if let Some(inst) = instance
            && !encounter_has_npc(inst, id)
            && let [(npc, _)] = listed.as_slice()
        {
            self.npcs.insert((inst, *npc), id);
        }
        let won = field(f, 2) == "1";
        let boss = instance.and_then(|inst| {
            listed
                .iter()
                .find(|(npc, _)| self.boss_of_npc(inst, *npc) == Some(id))
        });
        let hp_pct = match boss {
            Some((_, pct)) => Some(*pct),
            None => listed.iter().map(|(_, pct)| *pct).reduce(f64::max),
        };
        self.ends.push(End {
            seen,
            id,
            won,
            ms: fight_ms(f, 3),
            hp_pct: (!won).then_some(hp_pct).flatten(),
        });
    }

    pub(crate) fn note_kill(&mut self, instance: i64, encounter: i64, at: i64, run: Option<usize>) {
        self.killed.insert((instance, encounter), (at, run));
    }

    pub(crate) fn move_run(&mut self, old: usize, new: usize, from: i64) {
        let moves = |s: &mut Seen| {
            if s.run == Some(old) && s.at >= from {
                s.run = Some(new);
            }
        };
        self.bosses.iter_mut().for_each(|b| moves(&mut b.seen));
        self.ends.iter_mut().for_each(|e| moves(&mut e.seen));
        for (at, run) in self.killed.values_mut() {
            if *run == Some(old) && *at >= from {
                *run = Some(new);
            }
        }
    }

    pub(crate) fn boss_of_npc(&self, instance: i64, npc: i64) -> Option<i64> {
        self.npcs
            .get(&(instance, npc))
            .copied()
            .or_else(|| boss_npc_to_encounter(instance, npc))
    }

    pub(crate) fn corpse_kill(
        &self,
        instance: i64,
        encounter: i64,
        at: i64,
        run: Option<usize>,
    ) -> Option<i64> {
        let (killed_at, killed_run) = *self.killed.get(&(instance, encounter))?;
        let near = (0..=CORPSE_MS).contains(&(at - killed_at));
        let same_run = run.is_some() && killed_run == run && at >= killed_at;
        (near || same_run).then_some(killed_at)
    }

    pub(crate) fn first_loot(&mut self, encounter: i64, corpse: &str, item: i64) -> bool {
        self.looted.insert((encounter, corpse.to_string(), item))
    }

    pub(crate) fn finish(self) -> Fights {
        let Bosses {
            bosses,
            starts,
            ends,
            ..
        } = self;
        let near = |a: i64, b: i64| (a - b).abs() < SAME_KILL_MS;
        let won_near = |id: i64, at: i64| {
            ends.iter()
                .any(|e| e.won && e.id == id && near(e.seen.at, at))
        };
        let called = |id: i64, at: i64| {
            starts
                .iter()
                .filter(|s| s.id == id && s.at <= at && !s.name.is_empty())
                .max_by_key(|s| s.at)
                .map(|s| s.name.clone())
                .or_else(|| encounter_name(id).map(str::to_string))
                .unwrap_or_default()
        };
        let nearest_end = |id: i64, at: i64| {
            ends.iter()
                .filter(|e| e.won && e.id == id && near(e.seen.at, at))
                .min_by_key(|e| (e.seen.at - at).abs())
        };

        let mut lines: Vec<Boss> = Vec::new();
        for mut b in bosses {
            let lost_just_before = |id: i64| {
                ends.iter().any(|e| {
                    !e.won && e.id == id && (0..WIPE_B_MS).contains(&(b.seen.at - e.seen.at))
                })
            };
            if b.id
                .is_some_and(|id| lost_just_before(id) && !won_near(id, b.seen.at))
            {
                continue;
            }
            if b.id.is_none() {
                b.id = ends
                    .iter()
                    .filter(|e| e.won && near(e.seen.at, b.seen.at))
                    .min_by_key(|e| (e.seen.at - b.seen.at).abs())
                    .map(|e| e.id);
            }
            lines.push(b);
        }

        let mut kills: Vec<Kill> = Vec::new();
        let mut last: Option<(i64, Option<i64>, &str)> = None;
        for b in &lines {
            let key = (b.seen.at, b.id, b.name.as_str());
            if last.is_some_and(|(at, id, name)| {
                id == b.id && (b.id.is_some() || name == b.name) && b.seen.at - at < SAME_KILL_MS
            }) {
                continue;
            }
            last = Some(key);
            let name = match b.id {
                Some(id) if b.name.is_empty() => called(id, b.seen.at),
                _ => b.name.clone(),
            };
            kills.push(Kill {
                seen: b.seen,
                id: b.id,
                name,
                duration_ms: b.id.and_then(|id| nearest_end(id, b.seen.at)?.ms),
                source: "B",
            });
        }
        for e in ends.iter().filter(|e| e.won) {
            let beside = lines
                .iter()
                .any(|b| b.id == Some(e.id) && near(b.seen.at, e.seen.at));
            if !beside {
                kills.push(Kill {
                    seen: e.seen,
                    id: Some(e.id),
                    name: called(e.id, e.seen.at),
                    duration_ms: e.ms,
                    source: "E",
                });
            }
        }
        kills.sort_by_key(|k| k.seen.at);

        let mut wipes: Vec<Wipe> = Vec::new();
        let mut last_wipe_at: BTreeMap<i64, i64> = BTreeMap::new();
        for e in ends.iter().filter(|e| !e.won) {
            let again = last_wipe_at
                .get(&e.id)
                .is_some_and(|at| e.seen.at - at < SAME_WIPE_MS);
            last_wipe_at.insert(e.id, e.seen.at);
            if again {
                continue;
            }
            wipes.push(Wipe {
                seen: e.seen,
                id: e.id,
                name: called(e.id, e.seen.at),
                duration_ms: e.ms,
                hp_pct: e.hp_pct,
            });
        }
        Fights { kills, wipes }
    }
}
