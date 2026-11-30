//! The other players a character was grouped with in one session (`group_mates`, from `GM`, `GP` and `GL m`). The names
//! are the ones the upload carries, not pseudonyms. docs/ROWS.md has the row.

use crate::group::name_key;
use crate::rows::Rows;
use crate::talents::Ctx;
use std::collections::BTreeMap;

const MIN_MS: i64 = 1000;

struct Mate {
    name: String,
    class: String,
    friend: bool,
    guild_mate: bool,
    since: Option<i64>,
    ms: i64,
    first: Option<(i64, Option<i64>, Option<i64>)>,
}

/// Who was in the group and for how long. Only a `GM` line puts a player in the group; `GL m` lines, wherever they
/// stand in the session, give the class and the flags.
pub struct Mates {
    own_key: String,
    floor: i64,
    by_key: BTreeMap<String, Mate>,
}

impl Mates {
    pub fn new(own_key: &str) -> Self {
        Mates {
            own_key: own_key.to_string(),
            floor: i64::MIN,
            by_key: BTreeMap::new(),
        }
    }

    /// The session began at `t`: a stretch that began before it counts from here.
    pub fn on_started(&mut self, t: i64) {
        self.floor = t;
    }

    fn entry(&mut self, key: String, name: &str) -> &mut Mate {
        self.by_key.entry(key).or_insert_with(|| Mate {
            name: name.to_string(),
            class: String::new(),
            friend: false,
            guild_mate: false,
            since: None,
            ms: 0,
            first: None,
        })
    }

    pub fn join(&mut self, ctx: &Ctx, name: &str) {
        let key = name_key(name);
        if key.is_empty() || key == self.own_key {
            return;
        }
        let mate = self.entry(key, name);
        if mate.since.is_none() {
            mate.since = Some(ctx.at);
            mate.first.get_or_insert((ctx.at, ctx.level, ctx.zone_id));
        }
    }

    pub fn leave(&mut self, at: i64, name: &str) {
        let floor = self.floor;
        if let Some(m) = self.by_key.get_mut(&name_key(name)) {
            Self::close(m, at, floor);
        }
    }

    /// Everyone still in the group leaves: the uploader went solo, or the session ended.
    pub fn leave_all(&mut self, at: i64) {
        let floor = self.floor;
        for m in self.by_key.values_mut() {
            Self::close(m, at, floor);
        }
    }

    pub fn look(&mut self, name: &str, class: &str, friend: bool, guild_mate: bool) {
        let key = name_key(name);
        if key.is_empty() || key == self.own_key {
            return;
        }
        let mate = self.entry(key, name);
        if !class.is_empty() {
            mate.class = class.to_string();
        }
        mate.friend |= friend;
        mate.guild_mate |= guild_mate;
    }

    fn close(m: &mut Mate, at: i64, floor: i64) {
        if let Some(since) = m.since.take() {
            m.ms += (at - since.max(floor)).max(0);
        }
    }

    /// Close what is still open at the session's end and write one row for each player grouped with for a second.
    pub fn finish(&mut self, session: i64, end: i64, w: &mut Rows) {
        self.leave_all(end);
        for m in self.by_key.values().filter(|m| m.ms >= MIN_MS) {
            let Some((at, level, zone_id)) = m.first else {
                continue;
            };
            Ctx {
                session,
                at: at.max(self.floor),
                level,
                zone_id,
            }
            .begin(w, "group_mates");
            w.str("who", &m.name)
                .text("class_file", &m.class)
                .bool("friend", m.friend)
                .bool("guild_mate", m.guild_mate)
                .int("seconds", m.ms / 1000);
            w.end();
        }
    }
}
