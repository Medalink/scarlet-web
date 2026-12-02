//! Newline-delimited JSON rows, written with a fixed key order.

use std::fmt::Write;

pub struct Rows<'a> {
    out: &'a mut String,
    pub count: usize,
}

impl<'a> Rows<'a> {
    pub fn new(out: &'a mut String) -> Self {
        Rows { out, count: 0 }
    }

    /// Start a row of `table`.
    pub fn begin(&mut self, table: &str) {
        self.out.push_str("{\"t\":\"");
        self.out.push_str(table);
        self.out.push('"');
        self.count += 1;
    }

    pub fn int(&mut self, key: &str, v: i64) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":{v}");
        self
    }

    pub fn opt(&mut self, key: &str, v: Option<i64>) -> &mut Self {
        match v {
            Some(v) => self.int(key, v),
            None => self.null(key),
        }
    }

    pub fn null(&mut self, key: &str) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":null");
        self
    }

    pub fn bool(&mut self, key: &str, v: bool) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":{v}");
        self
    }

    pub fn opt_bool(&mut self, key: &str, v: Option<bool>) -> &mut Self {
        match v {
            Some(v) => self.bool(key, v),
            None => self.null(key),
        }
    }

    /// A finite decimal, written in its shortest form.
    pub fn num(&mut self, key: &str, v: f64) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":{v}");
        self
    }

    /// Finite decimals as an array.
    pub fn nums(&mut self, key: &str, v: &[f64]) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":[");
        for (i, n) in v.iter().enumerate() {
            if i > 0 {
                self.out.push(',');
            }
            let _ = write!(self.out, "{n}");
        }
        self.out.push(']');
        self
    }

    /// A number with two decimals, or null when none or not finite.
    pub fn opt_f64(&mut self, key: &str, v: Option<f64>) -> &mut Self {
        match v.filter(|v| v.is_finite()) {
            Some(v) => {
                let _ = write!(self.out, ",\"{key}\":{v:.2}");
                self
            }
            None => self.null(key),
        }
    }

    pub fn str(&mut self, key: &str, v: &str) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":");
        self.quoted(v);
        self
    }

    /// A string, or null when empty.
    pub fn text(&mut self, key: &str, v: &str) -> &mut Self {
        if v.is_empty() {
            self.null(key)
        } else {
            self.str(key, v)
        }
    }

    /// An object of strings, in the order given.
    pub fn str_map<'v>(
        &mut self,
        key: &str,
        v: impl IntoIterator<Item = (&'v str, &'v str)>,
    ) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":{{");
        for (i, (name, s)) in v.into_iter().enumerate() {
            if i > 0 {
                self.out.push(',');
            }
            self.quoted(name);
            self.out.push(':');
            self.quoted(s);
        }
        self.out.push('}');
        self
    }

    /// An object of finite decimals, in the order given.
    pub fn num_map<'v>(
        &mut self,
        key: &str,
        v: impl IntoIterator<Item = (&'v str, f64)>,
    ) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":{{");
        for (i, (name, n)) in v.into_iter().enumerate() {
            if i > 0 {
                self.out.push(',');
            }
            self.quoted(name);
            let _ = write!(self.out, ":{n}");
        }
        self.out.push('}');
        self
    }

    pub fn strs(&mut self, key: &str, v: &[&str]) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":[");
        for (i, s) in v.iter().enumerate() {
            if i > 0 {
                self.out.push(',');
            }
            self.quoted(s);
        }
        self.out.push(']');
        self
    }

    pub fn end(&mut self) {
        self.out.push_str("}\n");
    }

    /// A value already written as JSON.
    pub fn raw(&mut self, key: &str, json: &str) -> &mut Self {
        let _ = write!(self.out, ",\"{key}\":{json}");
        self
    }

    fn quoted(&mut self, v: &str) {
        quote_into(self.out, v);
    }
}

/// `v` as a JSON string.
pub fn quote(v: &str) -> String {
    let mut out = String::with_capacity(v.len() + 2);
    quote_into(&mut out, v);
    out
}

fn quote_into(out: &mut String, v: &str) {
    out.push('"');
    for c in v.chars() {
        match c {
            '"' => out.push_str("\\\""),
            '\\' => out.push_str("\\\\"),
            '\n' => out.push_str("\\n"),
            '\r' => out.push_str("\\r"),
            '\t' => out.push_str("\\t"),
            c if (c as u32) < 0x20 => {
                let _ = write!(out, "\\u{:04x}", c as u32);
            }
            c => out.push(c),
        }
    }
    out.push('"');
}
