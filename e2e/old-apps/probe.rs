use scarlet::upload::{config, keys, session::Session};
use std::collections::BTreeMap;
use std::path::Path;

fn show<T: std::fmt::Display>(call: &str, result: Result<T, scarlet::upload::Error>) {
    match result {
        Ok(detail) => println!("{call}\tok\t{detail}"),
        Err(error) => println!("{call}\tfail\t{error}"),
    }
}

fn key_names(value: &serde_json::Value) -> String {
    match value.as_object() {
        Some(map) => map.keys().cloned().collect::<Vec<_>>().join(","),
        None => format!("a {}", if value.is_array() { "list" } else { "value" }),
    }
}

fn main() {
    let args: Vec<String> = std::env::args().collect();
    let cfg = config::load(Path::new(&args[1])).expect("settings");
    let store = keys::system_store();
    let mut session = Session::open(&cfg, Path::new(&args[2]), store.as_ref(), false)
        .expect("session")
        .expect("no install key");
    let character = &args[3];
    show("me", session.me().map(|me| format!("linked={} characters={}", me.linked, me.characters)));
    show("feats", session.feats().map(|answer| key_names(&answer)));
    show("feats_seen", session.feats_seen(character, &BTreeMap::from([("probe".to_string(), 1u8)])).map(|_| "accepted"));
    show("class_page", session.class_page(character).map(|answer| key_names(&answer)));
}
