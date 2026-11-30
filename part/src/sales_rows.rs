//! The rows of `scarlet-part sales`: one character's parts of the groups `loot`, `economy`, `imports` and `names` are read
//! one at a time, the lines the sales rule reads are kept, and when the last part is in the rule runs over all of them in
//! time order (docs/ROWS.md, "Sales rows"; docs/DESIGN.md, "Sales and holdings").

use crate::build::{at_near, parse_header};
use crate::rows::Rows;
use crate::sales::{Sales, Via};
use crate::wire::{self, MAX_DECOMPRESSED};
use std::collections::BTreeMap;
use std::io::Read;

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

struct Line {
    ms: i64,
    group: usize,
    session: i64,
    index: usize,
    code: &'static str,
    fields: Vec<String>,
}

/// The lines of one character's parts, collected one part at a time.
#[derive(Default)]
pub struct SalesRows {
    character: Option<String>,
    lines: Vec<Line>,
    prices: BTreeMap<i64, (i64, i64)>,
}

impl SalesRows {
    pub fn new() -> Self {
        Self::default()
    }

    /// Keeps the lines of one part that the rule reads. A part of another group is ignored; a part with no valid header or
    /// of another character than the first is an error. A line whose time is not near its part's start is skipped, and
    /// its time still counts for the lines after it, since the writer stores each time against the line before.
    pub fn add(&mut self, text: &str) -> Result<(), String> {
        let (character, session, group) =
            parse_header(text).ok_or_else(|| "a part has no valid header".to_string())?;
        let Some(rank) = GROUPS.iter().position(|g| *g == group) else {
            return Ok(());
        };
        match &self.character {
            Some(first) if first != character => {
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
            let Some(code) = READ
                .iter()
                .find(|(g, c)| *g == group && *c == code)
                .map(|(_, c)| *c)
            else {
                continue;
            };
            self.lines.push(Line {
                ms: t,
                group: rank,
                session,
                index,
                code,
                fields: f.map(str::to_string).collect(),
            });
        }
        Ok(())
    }

    fn add_vendor_list(&mut self, at: i64, f: &[&str]) {
        for entry in f.get(2).unwrap_or(&"").split(',') {
            let mut e = entry.split(':');
            let id = e.next().and_then(|v| v.trim().parse::<i64>().ok());
            let price = e.next().and_then(|v| v.trim().parse::<i64>().ok());
            let stack = e.next().and_then(|v| v.trim().parse::<i64>().ok());
            let cost = e.nth(1).unwrap_or("").trim();
            let (Some(id), Some(price), Some(stack)) = (id, price, stack) else {
                continue;
            };
            if !cost.is_empty() || price < 1 || stack < 1 {
                continue;
            }
            let each = price.saturating_add(stack - 1) / stack;
            let seen = self.prices.entry(id).or_insert((each, at));
            seen.0 = seen.0.min(each);
            seen.1 = seen.1.max(at);
        }
    }

    /// Runs the rule over every line kept and writes the rows: `sale`, `holding` and `vendor_price`, then the one
    /// `sales_summary`. Fails when the rule's own totals do not add up.
    pub fn write(mut self, out: &mut String) -> Result<usize, String> {
        self.lines
            .sort_by_key(|l| (l.ms, l.group, l.session, l.index));
        let sales = Sales::build(
            self.lines
                .iter()
                .map(|l| (l.ms, l.code, l.fields.as_slice())),
        );
        sales.check()?;
        let mut rows = Rows::new(out);
        for c in sales.credits() {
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
        }
        for h in sales.held_lots() {
            rows.begin("holding");
            rows.int("item_id", h.item)
                .int("units", h.units)
                .int("obtained_at", h.ms);
            rows.end();
        }
        for (item, (copper, at)) in &self.prices {
            rows.begin("vendor_price");
            rows.int("item_id", *item)
                .int("copper", *copper)
                .int("at", *at);
            rows.end();
        }
        rows.begin("sales_summary");
        rows.int("total", sales.total)
            .int("attributed", sales.attributed)
            .int("unattributed", sales.unattributed)
            .int("auction_sales", sales.auction_sales as i64)
            .int("vendor_sales", sales.vendor_sales as i64)
            .int("unpaid_notices", sales.unpaid_notices as i64);
        rows.end();
        Ok(rows.count)
    }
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
