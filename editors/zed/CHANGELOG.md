# Changelog

## 0.1.0

- The `Phem` language for the `.phem` files, with the Phem Tree-sitter grammar
  (`editors/tree-sitter-phem/`): the colors of the PHP code, the markup and the Twig code, the
  brackets and the indentation of the markup, and the JavaScript and CSS in `<script>` and
  `<style>`.
- Zed adds the closing tag when you type the `>` of a start tag. In the markup, the comment
  toggle writes a Twig comment (`{# #}`).
- The extension starts `vendor/bin/phemc lsp` of the project. The `lsp.phem` settings give the
  initialization options (`sourceDir`, `buildDir`) and another `phemc` (`binary`).
