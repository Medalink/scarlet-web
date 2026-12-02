//! The combat log fights of the `combatlog` group: `FT`, `FP`, `FZ`, `FS`, `FE`, `FI`, `FD` and `FA`. Each line is one
//! row of its own table; nothing is carried between lines except which fights and players were already read.
//! docs/ROWS.md has the rows and docs/DESIGN.md says how ingest counts a fight once.

use crate::decode::{field, num};
use crate::rows::{Rows, quote};
use crate::talents::Ctx;
use std::collections::HashSet;

const MAX_STATS: usize = 64;
const MAX_TALENTS: usize = 400;
const MAX_GEAR: usize = 40;
const MAX_AURAS: usize = 400;
const MAX_HITS: usize = 5;

/// Whether `code` is a line code this module reads.
pub fn is_code(code: &str) -> bool {
    matches!(code, "FT" | "FP" | "FZ" | "FS" | "FE" | "FI" | "FD" | "FA")
}

#[derive(Default)]
pub struct CombatFights {
    fights: HashSet<i64>,
    players: HashSet<(i64, i64)>,
}

fn decimal(f: &[&str], i: usize) -> Option<f64> {
    field(f, i)
        .trim()
        .parse::<f64>()
        .ok()
        .filter(|v| v.is_finite())
}

fn flag(s: &str) -> Option<bool> {
    match s {
        "1" => Some(true),
        "0" => Some(false),
        _ => None,
    }
}

fn whole(s: &str) -> Option<i64> {
    s.trim().parse::<i64>().ok()
}

fn json_int(s: &str) -> String {
    whole(s).map_or_else(|| "null".into(), |v| v.to_string())
}

fn json_list(s: &str, sep: char) -> String {
    let items: Vec<String> = s
        .split(sep)
        .filter_map(|p| whole(p).map(|v| v.to_string()))
        .collect();
    format!("[{}]", items.join(","))
}

fn json_int_or_text(s: &str) -> String {
    match whole(s) {
        Some(v) => v.to_string(),
        None if s.is_empty() => "null".into(),
        None => quote(s),
    }
}

fn stats(s: &str) -> String {
    let items: Vec<String> = s
        .split(',')
        .take(MAX_STATS)
        .map(|p| whole(p).unwrap_or(0).to_string())
        .collect();
    format!("[{}]", items.join(","))
}

fn talents(s: &str) -> String {
    let items: Vec<String> = s
        .split(',')
        .filter(|t| !t.is_empty())
        .take(MAX_TALENTS)
        .map(|t| {
            let mut it = t.split(':');
            let mut next = || whole(it.next().unwrap_or("")).unwrap_or(0);
            format!("[{},{},{}]", next(), next(), next())
        })
        .collect();
    format!("[{}]", items.join(","))
}

fn gear(s: &str) -> String {
    let items: Vec<String> = s
        .split(',')
        .filter(|g| !g.is_empty())
        .take(MAX_GEAR)
        .map(|g| {
            let p: Vec<&str> = g.split(':').collect();
            format!(
                "{{\"slot\":{},\"item\":{},\"enchant\":{},\"gems\":{},\"bonus\":{}}}",
                json_int(field(&p, 0)),
                json_int(field(&p, 1)),
                json_int(field(&p, 2)),
                json_list(field(&p, 3), '+'),
                json_list(field(&p, 4), '+'),
            )
        })
        .collect();
    format!("[{}]", items.join(","))
}

fn auras(s: &str) -> String {
    let items: Vec<String> = s
        .split(',')
        .filter(|a| !a.is_empty())
        .take(MAX_AURAS)
        .map(|a| {
            let p: Vec<&str> = a.split(':').collect();
            let stacks = whole(field(&p, 1)).unwrap_or(1);
            format!(
                "{{\"spell\":{},\"stacks\":{stacks}}}",
                json_int(field(&p, 0))
            )
        })
        .collect();
    format!("[{}]", items.join(","))
}

fn hits(s: &str) -> String {
    let items: Vec<String> = s
        .split(',')
        .filter(|h| !h.is_empty())
        .take(MAX_HITS)
        .map(|h| {
            let p: Vec<&str> = h.split(':').collect();
            format!(
                "{{\"spell\":{},\"amount\":{},\"overkill\":{},\"by\":{}}}",
                json_int_or_text(field(&p, 0)),
                json_int(field(&p, 1)),
                json_int(field(&p, 2)),
                json_int_or_text(field(&p, 3)),
            )
        })
        .collect();
    format!("[{}]", items.join(","))
}

impl CombatFights {
    /// Read one `F` line. A line with no fight number, or a player line with no player number, writes nothing.
    pub fn on_line(&mut self, ctx: &Ctx, w: &mut Rows, code: &str, f: &[&str]) {
        let Some(fight) = num(f, 0) else {
            return;
        };
        if code == "FT" {
            if self.fights.insert(fight) {
                Self::on_ft(ctx, w, fight, f);
            }
            return;
        }
        if code == "FE" {
            Self::on_fe(ctx, w, fight, f);
            return;
        }
        let Some(p) = num(f, if code == "FS" || code == "FI" { 2 } else { 1 }) else {
            return;
        };
        match code {
            "FP" => {
                if self.players.insert((fight, p)) {
                    Self::on_fp(ctx, w, fight, p, f);
                }
            }
            "FZ" => Self::on_fz(ctx, w, fight, p, f),
            "FS" => Self::on_fs(ctx, w, fight, p, f),
            "FI" => Self::on_fi(ctx, w, fight, p, f),
            "FD" => Self::on_fd(ctx, w, fight, p, f),
            "FA" => Self::on_fa(ctx, w, fight, p, f),
            _ => {}
        }
    }

    fn on_ft(ctx: &Ctx, w: &mut Rows, fight: i64, f: &[&str]) {
        ctx.begin(w, "fight_uploads");
        w.int("fight_no", fight)
            .text("kind", field(f, 1))
            .text("encounter_ids", field(f, 2))
            .opt("difficulty_id", num(f, 3))
            .opt("group_size", num(f, 4))
            .opt_bool("success", flag(field(f, 5)))
            .opt_f64("seconds", decimal(f, 6))
            .text("instance_key", field(f, 7))
            .int("events", num(f, 8).unwrap_or(0))
            .text("name", field(f, 9));
        w.end();
    }

    fn on_fp(ctx: &Ctx, w: &mut Rows, fight: i64, p: i64, f: &[&str]) {
        ctx.begin(w, "fight_players");
        w.int("fight_no", fight)
            .int("p", p)
            .text("guid", field(f, 2))
            .text("name", field(f, 3))
            .text("class_file", field(f, 4))
            .opt("spec_id", num(f, 5))
            .opt("player_level", num(f, 6))
            .opt_f64("active_seconds", decimal(f, 7))
            .bool("logger", field(f, 8) == "1");
        w.end();
    }

    fn on_fz(ctx: &Ctx, w: &mut Rows, fight: i64, p: i64, f: &[&str]) {
        ctx.begin(w, "fight_loadouts");
        w.int("fight_no", fight)
            .int("p", p)
            .raw("stats", &stats(field(f, 2)))
            .raw("talents", &talents(field(f, 3)))
            .raw("gear", &gear(field(f, 4)))
            .raw("auras", &auras(field(f, 5)));
        w.end();
    }

    fn on_fs(ctx: &Ctx, w: &mut Rows, fight: i64, p: i64, f: &[&str]) {
        ctx.begin(w, "fight_spells");
        w.int("fight_no", fight)
            .text("kind", field(f, 1))
            .int("p", p)
            .opt("by_npc", num(f, 3))
            .int("spell_id", num(f, 4).unwrap_or(0))
            .int("amount", num(f, 5).unwrap_or(0))
            .int("overflow", num(f, 6).unwrap_or(0))
            .int("count", num(f, 7).unwrap_or(0))
            .int("crits", num(f, 8).unwrap_or(0))
            .int("misses", num(f, 9).unwrap_or(0))
            .int("absorbed", num(f, 10).unwrap_or(0));
        w.end();
    }

    fn on_fe(ctx: &Ctx, w: &mut Rows, fight: i64, f: &[&str]) {
        let Some(npc) = num(f, 1) else {
            return;
        };
        ctx.begin(w, "fight_creatures");
        w.int("fight_no", fight)
            .int("npc_id", npc)
            .int("seen", num(f, 2).unwrap_or(0))
            .int("died", num(f, 3).unwrap_or(0))
            .int("damage", num(f, 4).unwrap_or(0));
        w.end();
    }

    fn on_fi(ctx: &Ctx, w: &mut Rows, fight: i64, p: i64, f: &[&str]) {
        ctx.begin(w, "fight_actions");
        w.int("fight_no", fight)
            .text("kind", field(f, 1))
            .int("p", p)
            .int("spell_id", num(f, 3).unwrap_or(0))
            .opt("extra_spell_id", num(f, 4))
            .int("count", num(f, 5).unwrap_or(0));
        w.end();
    }

    fn on_fd(ctx: &Ctx, w: &mut Rows, fight: i64, p: i64, f: &[&str]) {
        ctx.begin(w, "fight_deaths");
        w.int("fight_no", fight)
            .int("p", p)
            .opt_f64("seconds", decimal(f, 2))
            .opt("x", num(f, 3))
            .opt("y", num(f, 4))
            .opt("ui_map_id", num(f, 5))
            .raw("hits", &hits(field(f, 6)));
        w.end();
    }

    fn on_fa(ctx: &Ctx, w: &mut Rows, fight: i64, p: i64, f: &[&str]) {
        ctx.begin(w, "fight_auras");
        w.int("fight_no", fight)
            .int("p", p)
            .text("type", field(f, 2))
            .int("spell_id", num(f, 3).unwrap_or(0))
            .opt_f64("seconds", decimal(f, 4))
            .int("applies", num(f, 5).unwrap_or(0))
            .opt("max_stacks", num(f, 6));
        w.end();
    }
}
