//! The creatures met inside a dungeon: the enemies of a `DM e` line become `creature_sightings` rows, and the dungeon
//! bosses and rares met get their catalog name when no `N` line named them (docs/ROWS.md, `creature_sightings`, `names`).

use crate::decode::{field, prefix};
use crate::dungeons_ref;
use crate::rows::Rows;
use crate::tables::leading_id;
use crate::talents::Ctx;
use std::collections::{BTreeSet, HashSet};

/// The enemies one `DM e` line lists as npcIDs; class files, `p`, out-of-range and malformed tokens are skipped.
pub fn enemies(f: &[&str]) -> Vec<i64> {
    field(f, 5)
        .split(',')
        .take(15)
        .filter_map(|token| leading_id(token.split(':').next()?))
        .filter_map(|id| i32::try_from(id).ok())
        .map(i64::from)
        .collect()
}

/// The npcID a `K`, `NS`, `LO` or `LW` line names, if it names a creature.
pub fn npc_of(code: &str, f: &[&str]) -> Option<i64> {
    let (kind, id) = match code {
        "K" | "NS" => ("c", field(f, 0)),
        "LO" => (field(f, 0), field(f, 1)),
        "LW" => (field(f, 1), field(f, 2)),
        _ => return None,
    };
    if kind != "c" {
        return None;
    }
    leading_id(id).and_then(|n| i64::try_from(n).ok())
}

struct PendingSighting {
    session: i64,
    at: i64,
    level: Option<i64>,
    zone_id: i64,
    npc: i64,
}

#[derive(Default)]
pub struct DungeonNpcs {
    sighted: HashSet<(i64, i64)>,
    pending_keys: HashSet<(i64, i64)>,
    pending: Vec<PendingSighting>,
    met: BTreeSet<i64>,
}

impl DungeonNpcs {
    /// An `NS` line already wrote the sighting of this npc here.
    pub fn sighted(&mut self, zone_id: Option<i64>, npc: i64) {
        if let Some(zone) = zone_id {
            self.sighted.insert((zone, npc));
        }
    }

    pub fn met(&mut self, npc: i64) {
        self.met.insert(npc);
    }

    /// Stage one `creature_sightings` candidate for each enemy of a `DM e` line inside a dungeon, flushed at session
    /// end only when no `NS` line wrote that `(zone_id, npc)` anywhere in the session.
    pub fn on_enemies(&mut self, here: &Ctx, f: &[&str], write: bool) {
        for npc in enemies(f) {
            self.met(npc);
            let Some(zone_id) = here.zone_id.filter(|z| *z < 0 && write) else {
                continue;
            };
            if self.sighted.contains(&(zone_id, npc)) || !self.pending_keys.insert((zone_id, npc)) {
                continue;
            }
            self.pending.push(PendingSighting {
                session: here.session,
                at: here.at,
                level: here.level,
                zone_id,
                npc,
            });
        }
    }

    /// Write staged `DM e` sightings for `(zone_id, npc)` pairs no `NS` line wrote during the session.
    pub fn flush_enemies(&mut self, w: &mut Rows) {
        for row in std::mem::take(&mut self.pending) {
            if self.sighted.contains(&(row.zone_id, row.npc)) {
                continue;
            }
            prefix(
                w,
                "creature_sightings",
                row.session,
                row.at,
                row.level,
                Some(row.zone_id),
            );
            w.int("npc_id", row.npc)
                .null("npc_level")
                .null("classification")
                .null("creature_type")
                .null("family")
                .null("reaction")
                .null("map")
                .null("cell_x")
                .null("cell_y");
            w.end();
        }
    }

    /// The catalog names of the bosses and rares met, for those `named` lacks.
    pub fn catalog_names(&self, named: impl Fn(i64) -> bool) -> Vec<(i64, &'static str)> {
        self.met
            .iter()
            .filter(|npc| !named(**npc))
            .filter_map(|npc| {
                let name = dungeons_ref::npc_name(i32::try_from(*npc).ok()?)?;
                Some((*npc, name))
            })
            .collect()
    }
}
