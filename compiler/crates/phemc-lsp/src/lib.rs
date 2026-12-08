//! The language server of `.phem` files. It gives the diagnostics of the compiler as the user
//! types, with their quick fixes and Organize Imports, and the completion, the signature help, the definition, the references,
//! the rename, the document highlight, the folding ranges, the semantic tokens, the tag editing, the hover, the outline, the workspace symbols of a tolerant parser that reads incomplete files, and the formatting of the markup.
//! It also finds the compiled files of a `.phem` file in the build directory.
//!
//! `phemc lsp` runs it. The `phem-lsp` binary runs it too: the editors bundle that binary,
//! compiled to WebAssembly (`wasm32-wasip1`), and run it with Node.

mod app_controllers;
mod app_index;
mod asset_call;
mod assets;
mod callable;
mod check;
mod classes;
mod compiled;
mod complete;
mod controllers;
mod data;
mod decl;
mod extract;
mod fixes;
mod folding;
mod highlight;
mod imports;
mod indent;
mod markup_classes;
mod moves;
mod organize;
mod php_value;
mod project;
mod references;
mod rename;
mod resolve;
mod router_cache;
mod scanner;
mod scope;
mod selection;
mod semantic_tokens;
mod server;
mod signature;
mod skeleton;
mod sources;
mod stimulus;
mod stubs;
mod symbols;
mod tags;
mod templates;
mod trans_call;
mod translations;
mod twig;
mod twig_extension;
mod types;
mod workspace_symbols;
mod wrap;
mod yaml;

#[cfg(test)]
mod tests;

pub use server::run;
