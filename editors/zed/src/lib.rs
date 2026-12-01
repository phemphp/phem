//! Starts `vendor/bin/phemc lsp` of the project for the `.phem` files.

use zed_extension_api::{self as zed, LanguageServerId, Result, serde_json, settings::LspSettings};

const PHEMC: &str = "vendor/bin/phemc";

struct PhemExtension;

impl zed::Extension for PhemExtension {
    fn new() -> Self {
        Self
    }

    fn language_server_command(&mut self, language_server_id: &LanguageServerId, worktree: &zed::Worktree) -> Result<zed::Command> {
        let binary = LspSettings::for_worktree(language_server_id.as_ref(), worktree)
            .ok()
            .and_then(|settings| settings.binary);

        // The `lsp.phem.binary` settings replace the phemc of the project.
        if let Some(path) = binary.as_ref().and_then(|binary| binary.path.clone()) {
            let args = binary.as_ref().and_then(|binary| binary.arguments.clone()).unwrap_or_else(|| vec!["lsp".into()]);
            let env = binary.and_then(|binary| binary.env).map(|env| env.into_iter().collect()).unwrap_or_default();

            return Ok(zed::Command { command: path, args, env });
        }

        // Zed doesn't read the gitignored `vendor/` directory, so a missing phemc is an error of the start.
        Ok(zed::Command {
            command: format!("{}/{PHEMC}", worktree.root_path()),
            args: vec!["lsp".into()],
            env: worktree.shell_env(),
        })
    }

    fn language_server_initialization_options(&mut self, language_server_id: &LanguageServerId, worktree: &zed::Worktree) -> Result<Option<serde_json::Value>> {
        // `sourceDir` and `buildDir` (see `phemc lsp`), from `lsp.phem.initialization_options`.
        Ok(LspSettings::for_worktree(language_server_id.as_ref(), worktree)
            .ok()
            .and_then(|settings| settings.initialization_options))
    }
}

zed::register_extension!(PhemExtension);
