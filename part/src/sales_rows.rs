//! The rows of `scarlet-part sales`: one character's parts of the groups `loot`, `economy`, `imports` and `names` are read
//! one at a time, the lines the sales rule reads are kept, and when the last part is in the rule runs over all of them in
//! time order (docs/ROWS.md, "Sales rows"; docs/DESIGN.md, "Sales and holdings").

use crate::build::{at_near, parse_header};
use crate::rows::Rows;
use crate::sales::{Sales, Via};
use crate::wire::{self, MAX_DECOMPRESSED};
use std::collections::{BTreeMap, HashSet};
use std::io::{Read, Write};

/// The groups a rebuild reads, in the order that breaks a tie between two lines at one millisecond.
pub const GROUPS: [&str; 4] = ["loot", "economy", "imports", "names"];

const READ: [(&str, &str); 6] = [
    ("loot", "I"),
    ("economy", "AU"),
    ("economy", "AV"),
    ("imports", "YS"),
    ("imports", "YU"),
    ("names", "IN"),
];

const VENDOR_LIST: (&str, &str) = ("economy", "VS");

/// What a vendor asks for one of each item on its list, as `(item, copper)`, from the fields of a `VS` line after its
/// code. A stack's price is divided by its size and rounded up. An entry bought with anything but money, or with no
/// price or stack size, has no asking price. The website and the app both read vendor lists through this.
pub fn vendor_asks<S: AsRef<str>>(fields: &[S]) -> Vec<(i64, i64)> {
    let Some(list) = fields.get(2) else {
        return Vec::new();
    };
    list.as_ref()
        .split(',')
        .filter_map(|entry| {
            let mut e = entry.split(':');
            let id = e.next()?.trim().parse::<i64>().ok()?;
            let price = e.next()?.trim().parse::<i64>().ok()?;
            let stack = e.next()?.trim().parse::<i64>().ok()?;
            let cost = e.nth(1).unwrap_or("").trim();
            (cost.is_empty() && price >= 1 && stack >= 1)
                .then(|| (id, price.saturating_add(stack - 1) / stack))
        })
        .collect()
}

struct Line {
    ms: i64,
    session: i64,
    start: u32,
    len: u32,
    index: u32,
    group: u8,
    code: u8,
}

const FLUSH_BYTES: usize = 64 << 10;

/// The lines of one character's parts, collected one part at a time. Each kept line costs its entry in `lines` and its
/// fields in `text`, which is one buffer for all of them, so a line allocates nothing of its own.
#[derive(Default)]
pub struct SalesRows {
    allowed: HashSet<String>,
    character: Option<String>,
    lines: Vec<Line>,
    text: String,
    prices: BTreeMap<i64, (i64, i64)>,
}

impl SalesRows {
    pub fn new() -> Self {
        Self::default()
    }

    /// The names the character is known by, its current one and its former ones (docs/DESIGN.md, Renames): a part whose
    /// header names one of them counts as the character's. Without any, only the first part's name is accepted.
    pub fn with_names(self, names: impl IntoIterator<Item = String>) -> Self {
        Self {
            allowed: names.into_iter().collect(),
            ..self
        }
    }

    /// Keeps the lines of one part that the rule reads. A part of another group is ignored; a part with no valid header
    /// or of a character that is neither the first part's nor one of the names given to `with_names` is an error. A line
    /// whose time is not near its part's start is skipped, and
    /// its time still counts for the lines after it, since the writer stores each time against the line before.
    pub fn add(&mut self, text: &str) -> Result<(), String> {
        let (character, session, group) =
            parse_header(text).ok_or_else(|| "a part has no valid header".to_string())?;
        let Some(rank) = GROUPS.iter().position(|g| *g == group) else {
            return Ok(());
        };
        let rank = rank as u8;
        match &self.character {
            Some(first) if first != character && !self.allowed.contains(character) => {
                return Err("parts of more than one character".to_string());
            }
            Some(_) => {}
            None => self.character = Some(character.to_string()),
        }
        let origin = session * 1000;
        let mut t = origin;
        for (index, line) in text
            .split('\n')
            .skip(1)
            .filter(|l| !l.is_empty())
            .enumerate()
        {
            let mut f = line.split('\t');
            let Some(dt) = f.next().and_then(|d| d.parse::<i64>().ok()) else {
                continue;
            };
            t = t.saturating_add(dt);
            if !at_near(origin, t) {
                continue;
            }
            let code = f.next().unwrap_or("");
            if (group, code) == VENDOR_LIST {
                self.add_vendor_list(t, f.collect::<Vec<_>>().as_slice());
                continue;
            }
            let Some(code) = READ.iter().position(|(g, c)| *g == group && *c == code) else {
                continue;
            };
            let too_long = || "the lines of a character are too long".to_string();
            let start = u32::try_from(self.text.len()).map_err(|_| too_long())?;
            for (n, field) in f.enumerate() {
                if n > 0 {
                    self.text.push('\t');
                }
                self.text.push_str(field);
            }
            let end = u32::try_from(self.text.len()).map_err(|_| too_long())?;
            self.lines.push(Line {
                ms: t,
                session,
                start,
                len: end - start,
                index: u32::try_from(index).map_err(|_| too_long())?,
                group: rank,
                code: code as u8,
            });
        }
        Ok(())
    }

    fn add_vendor_list(&mut self, at: i64, f: &[&str]) {
        for (id, each) in vendor_asks(f) {
            let seen = self.prices.entry(id).or_insert((each, at));
            seen.0 = seen.0.min(each);
            seen.1 = seen.1.max(at);
        }
    }

    /// Runs the rule over every line kept and writes the rows to `out`: `sale`, `holding` and `vendor_price`, then the one
    /// `sales_summary`. Fails when the rule's own totals do not add up.
    pub fn write(self, out: &mut String) -> Result<usize, String> {
        self.emit(|rows| {
            out.push_str(rows);
            Ok(())
        })
    }

    /// The same rows as `write`, handed to `out` as they are made, a few kilobytes at a time. The rule's totals are
    /// checked before the first byte is written.
    pub fn write_to(self, out: &mut impl Write) -> Result<usize, String> {
        self.emit(|rows| out.write_all(rows.as_bytes()).map_err(|e| e.to_string()))
    }

    fn emit(mut self, mut sink: impl FnMut(&str) -> Result<(), String>) -> Result<usize, String> {
        self.lines
            .sort_by_key(|l| (l.ms, l.group, l.session, l.index));
        let sales = Sales::build(self.lines.iter().map(|l| {
            let at = l.start as usize;
            (
                l.ms,
                READ[l.code as usize].1,
                &self.text[at..at + l.len as usize],
            )
        }));
        self.lines = Vec::new();
        self.text = String::new();
        sales.check()?;
        let mut buf = String::new();
        let mut count = 0;
        for c in sales.credits() {
            let mut rows = Rows::new(&mut buf);
            rows.begin("sale");
            rows.int("item_id", c.item)
                .int("units", c.units)
                .int("copper", c.copper)
                .str(
                    "via",
                    match c.via {
                        Via::Auction => "auction",
                        Via::Vendor => "vendor",
                    },
                )
                .int("obtained_at", c.origin_ms)
                .int("sold_at", c.sale_ms);
            rows.end();
            count += rows.count;
            drain(&mut buf, &mut sink, FLUSH_BYTES)?;
        }
        for h in sales.held_lots() {
            let mut rows = Rows::new(&mut buf);
            rows.begin("holding");
            rows.int("item_id", h.item)
                .int("units", h.units)
                .int("obtained_at", h.ms);
            rows.end();
            count += rows.count;
            drain(&mut buf, &mut sink, FLUSH_BYTES)?;
        }
        for (item, (copper, at)) in &self.prices {
            let mut rows = Rows::new(&mut buf);
            rows.begin("vendor_price");
            rows.int("item_id", *item)
                .int("copper", *copper)
                .int("at", *at);
            rows.end();
            count += rows.count;
            drain(&mut buf, &mut sink, FLUSH_BYTES)?;
        }
        let mut rows = Rows::new(&mut buf);
        rows.begin("sales_summary");
        rows.int("total", sales.total)
            .int("attributed", sales.attributed)
            .int("unattributed", sales.unattributed)
            .int("auction_sales", sales.auction_sales as i64)
            .int("vendor_sales", sales.vendor_sales as i64)
            .int("unpaid_notices", sales.unpaid_notices as i64);
        rows.end();
        count += rows.count;
        drain(&mut buf, &mut sink, 1)?;
        Ok(count)
    }
}

fn drain(
    buf: &mut String,
    sink: &mut impl FnMut(&str) -> Result<(), String>,
    min: usize,
) -> Result<(), String> {
    if !buf.is_empty() && buf.len() >= min {
        sink(buf)?;
        buf.clear();
    }
    Ok(())
}

/// Reads the stored parts of `input` (each a 4-byte little-endian length and the zstd body) one after another into `rows`,
/// holding one part's text at a time.
pub fn read_parts(input: &mut impl Read, rows: &mut SalesRows) -> Result<(), String> {
    let mut head = [0u8; 4];
    loop {
        match input.read(&mut head[..1]) {
            Ok(0) => return Ok(()),
            Ok(_) => {}
            Err(e) => return Err(e.to_string()),
        }
        input
            .read_exact(&mut head[1..])
            .map_err(|_| "cut length prefix".to_string())?;
        let len = u32::from_le_bytes(head) as usize;
        if len > MAX_DECOMPRESSED {
            return Err("a length prefix runs past the end".to_string());
        }
        let mut body = vec![0u8; len];
        input
            .read_exact(&mut body)
            .map_err(|_| "a length prefix runs past the end".to_string())?;
        rows.add(&wire::read_stored(&body)?)?;
    }
}
