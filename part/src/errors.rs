//! Scarlet's own errors: the `ER` lines the addon writes when its code fails (Scarlet FORMAT.md, "ER"). They
//! travel in parts of group `errors` under the session's key, the session decoder skips the group, and
//! `decode_errors` turns a session's parts into one `error` row per signature (kind, where and message). A part's
//! fields are untrusted: a kind the addon does not write, a count that is not a positive integer or a line that
//! is short is skipped, every text is cut to its limit, and a session keeps at most `MAX_SIGNATURES`.

use crate::build::{at_near, parse_header};
use crate::rows::Rows;
use std::collections::BTreeMap;

pub const GROUP: &str = "errors";

/// The line code of the group.
pub const CODE: &str = "ER";

const KINDS: [&str; 3] = ["e", "b", "f"];
const FIELDS: usize = 5;
const MAX_WHERE: usize = 80;
const MAX_MESSAGE: usize = 240;
const MAX_FRAME: usize = 80;
const MAX_FRAMES: usize = 8;
const MAX_COUNT: i64 = i32::MAX as i64;
pub const MAX_SIGNATURES: usize = 30;

struct Seen {
    count: i64,
    first_at: i64,
    last_at: i64,
    stack: String,
}

/// One `error` row for each signature of the session: `kind`, `where`, `message`, the highest `count` any
/// line gave it, `first_at` and `last_at` in epoch milliseconds, and the `stack` of its last line that had one,
/// whatever order the parts come in. Parts of other
/// groups are ignored. Rows come in signature order. Returns the number of rows.
pub fn decode_errors(parts: &[&str], out: &mut String) -> Result<usize, String> {
    let mut seen: BTreeMap<(String, String, String), Seen> = BTreeMap::new();
    for text in parts {
        let (_, session, group) =
            parse_header(text).ok_or_else(|| "a part has no valid header".to_string())?;
        if group != GROUP {
            continue;
        }
        let mut t = session * 1000;
        for line in text.split('\n').skip(1).filter(|l| !l.is_empty()) {
            let mut f = line.split('\t');
            let Some(dt) = f.next().and_then(|d| d.parse::<i64>().ok()) else {
                continue;
            };
            let Some(next) = t.checked_add(dt).filter(|t| at_near(session * 1000, *t)) else {
                continue;
            };
            t = next;
            if f.next() != Some(CODE) {
                continue;
            }
            let f: Vec<&str> = f.collect();
            if f.len() < FIELDS || !KINDS.contains(&f[0]) {
                continue;
            }
            let Some(count) = f[2]
                .parse::<i64>()
                .ok()
                .filter(|c| (1..=MAX_COUNT).contains(c))
            else {
                continue;
            };
            let place = clip(f[1], MAX_WHERE);
            let message = clip(f[3], MAX_MESSAGE);
            if place.is_empty() || message.is_empty() {
                continue;
            }
            let stack = f[4]
                .split('<')
                .map(|frame| clip(frame, MAX_FRAME))
                .filter(|frame| !frame.is_empty())
                .take(MAX_FRAMES)
                .collect::<Vec<_>>()
                .join("<");
            let key = (f[0].to_string(), place, message);
            if !seen.contains_key(&key) && seen.len() >= MAX_SIGNATURES {
                continue;
            }
            let entry = seen.entry(key).or_insert(Seen {
                count,
                first_at: t,
                last_at: t,
                stack: String::new(),
            });
            entry.count = entry.count.max(count);
            entry.first_at = entry.first_at.min(t);
            let newest = t >= entry.last_at;
            entry.last_at = entry.last_at.max(t);
            if entry.stack.is_empty() || (newest && !stack.is_empty()) {
                entry.stack = stack;
            }
        }
    }
    let mut rows = Rows::new(out);
    for ((kind, place, message), s) in &seen {
        rows.begin("error");
        rows.str("kind", kind)
            .str("where", place)
            .str("message", message)
            .int("count", s.count)
            .int("first_at", s.first_at)
            .int("last_at", s.last_at)
            .str("stack", &s.stack);
        rows.end();
    }
    Ok(rows.count)
}

fn clip(s: &str, max: usize) -> String {
    s.chars()
        .filter(|c| !c.is_control())
        .take(max)
        .collect::<String>()
        .trim()
        .to_string()
}
