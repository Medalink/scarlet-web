//! What a character wears: the `G`, `EN` and `GT` lines of a session replayed per equipment slot.
//! Each slot a line touched is written once, as its state at the session's end and the time of the
//! last line that set it (`gear` rows, docs/DESIGN.md "Data model", `character_gear`).
//!
//! A value the session never read is `null` and is unknown. An enchant of `0` and gems of `""` are
//! read and mean none, so the store can tell "no enchant" from "the line did not say".

use crate::decode::{field, num};
use crate::rows::Rows;

const SLOTS: usize = 19;
const TOOLTIP_CHARS: usize = 1200;
const MAX_ID: i64 = i32::MAX as i64;
const MAX_GEMS: usize = 4;
const TOOLTIP_LEAD_MS: i64 = 2000;

fn id_columns(code: &str) -> &'static [(usize, i64)] {
    match code {
        "G" => &[(1, 0), (2, -MAX_ID), (5, 0)],
        "EN" => &[(1, 0), (2, 0)],
        _ => &[(1, 0)],
    }
}

fn ids_in_range(code: &str, f: &[&str]) -> bool {
    id_columns(code)
        .iter()
        .all(|&(i, lowest)| num(f, i).is_none_or(|id| (lowest..=MAX_ID).contains(&id)))
}

#[derive(Default, Clone)]
struct Slot {
    touched: bool,
    item: Option<i64>,
    suffix: Option<i64>,
    enchant: Option<i64>,
    gems: Option<String>,
    tooltip: Option<String>,
    tooltip_at: i64,
    at: i64,
}

#[derive(Default)]
pub struct Gear {
    slots: [Slot; SLOTS],
}

fn slot_of(f: &[&str]) -> Option<usize> {
    match num(f, 0) {
        Some(s @ 1..=19) => Some((s - 1) as usize),
        _ => None,
    }
}

fn link_reading(enchant: &str, gems: &str) -> Option<(i64, String)> {
    let enchant = enchant.trim().parse::<i64>().ok()?;
    Some((enchant, gem_list(gems)))
}

fn gem_list(gems: &str) -> String {
    gems.split(',')
        .filter_map(|gem| gem.trim().parse::<i64>().ok())
        .filter(|id| (1..=MAX_ID).contains(id))
        .take(MAX_GEMS)
        .map(|id| id.to_string())
        .collect::<Vec<_>>()
        .join(",")
}

impl Slot {
    fn holds(&self, item: i64) -> bool {
        !self.touched || self.item == Some(item)
    }

    fn adopt(&mut self, item: i64) {
        self.touched = true;
        self.item = Some(item);
    }

    fn set_link(&mut self, t: i64, reading: Option<(i64, String)>, fresh_tooltip: bool) {
        let Some((enchant, gems)) = reading else {
            return;
        };
        let changed = self.enchant != Some(enchant) || self.gems.as_ref() != Some(&gems);
        if changed && !(fresh_tooltip && (0..=TOOLTIP_LEAD_MS).contains(&(t - self.tooltip_at))) {
            self.tooltip = None;
        }
        self.enchant = Some(enchant);
        self.gems = Some(gems);
        self.at = t;
    }
}

impl Gear {
    pub fn on_line(&mut self, t: i64, code: &str, f: &[&str]) {
        let Some(i) = slot_of(f) else {
            return;
        };
        if !ids_in_range(code, f) {
            return;
        }
        let item = num(f, 1).unwrap_or(0);
        let slot = &mut self.slots[i];
        match code {
            "G" => Self::on_g(slot, t, item, f),
            "EN" if item > 0 && slot.holds(item) => {
                if !slot.touched {
                    slot.adopt(item);
                }
                slot.set_link(t, link_reading(field(f, 2), field(f, 3)), true);
            }
            "GT" if item > 0 && slot.holds(item) => {
                let text: String = field(f, 2).chars().take(TOOLTIP_CHARS).collect();
                if text.is_empty() {
                    return;
                }
                if !slot.touched {
                    slot.adopt(item);
                }
                slot.tooltip = Some(text);
                slot.tooltip_at = t;
                slot.at = t;
            }
            _ => {}
        }
    }

    fn on_g(slot: &mut Slot, t: i64, item: i64, f: &[&str]) {
        if item <= 0 {
            *slot = Slot {
                touched: true,
                at: t,
                ..Slot::default()
            };
            return;
        }
        let suffix = num(f, 2).unwrap_or(0);
        let reading = link_reading(field(f, 5), field(f, 6));
        let same =
            slot.touched && slot.item == Some(item) && slot.suffix.is_none_or(|s| s == suffix);
        if same {
            slot.suffix = Some(suffix);
            slot.set_link(t, reading, false);
            return;
        }
        let (enchant, gems) = reading.unzip();
        *slot = Slot {
            touched: true,
            item: Some(item),
            suffix: Some(suffix),
            enchant,
            gems,
            tooltip: None,
            tooltip_at: 0,
            at: t,
        };
    }

    pub fn finish(&mut self, session: i64, w: &mut Rows) {
        for (i, slot) in self.slots.iter().enumerate().filter(|(_, s)| s.touched) {
            w.begin("gear");
            w.int("session", session)
                .int("slot", i as i64 + 1)
                .opt("item_id", slot.item)
                .opt("suffix_id", slot.suffix)
                .opt("enchant_id", slot.enchant);
            match &slot.gems {
                Some(gems) => w.str("gems", gems),
                None => w.null("gems"),
            };
            match &slot.tooltip {
                Some(text) => w.str("tooltip", text),
                None => w.null("tooltip"),
            };
            w.int("at", slot.at);
            w.end();
        }
    }
}
