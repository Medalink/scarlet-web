//! What a character's stats were: the `SC` lines of a session reduced to the last value of each known key and the time of
//! the line that set it (`stats` rows, docs/ROWS.md, `character_stats`). Every `SC` value is the full current value, so the
//! reason of the line is not read.

use std::collections::BTreeMap;

use crate::decode::field;
use crate::rows::Rows;

/// The keys of `SC` in FORMAT.md; a line with any other key is dropped.
pub const KEYS: [&str; 33] = [
    "str", "agi", "sta", "int", "spi", "armor", "hp", "mp", "ap", "rap", "crit", "rcrit", "scrit",
    "sp", "heal", "hit", "shit", "exp", "haste", "rhaste", "shaste", "swing", "regen", "dodge",
    "parry", "block", "rholy", "rfire", "rnature", "rfrost", "rshadow", "rarcane", "ilvl",
];

#[derive(Default)]
pub struct Stats {
    last: BTreeMap<&'static str, (f64, i64)>,
}

fn without_negative_zero(value: f64) -> f64 {
    if value == 0.0 { 0.0 } else { value }
}

impl Stats {
    pub fn on_line(&mut self, t: i64, f: &[&str]) {
        let Some(key) = KEYS.iter().find(|k| **k == field(f, 1).trim()) else {
            return;
        };
        let Ok(value) = field(f, 2).trim().parse::<f64>() else {
            return;
        };
        if value.is_finite() {
            self.last.insert(key, (without_negative_zero(value), t));
        }
    }

    pub fn finish(&mut self, session: i64, w: &mut Rows) {
        for (key, (value, at)) in &self.last {
            w.begin("stats");
            w.int("session", session)
                .str("key", key)
                .num("value", *value)
                .int("at", *at);
            w.end();
        }
    }
}
