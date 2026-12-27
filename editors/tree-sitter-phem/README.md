# tree-sitter-phem

The [Tree-sitter](https://tree-sitter.github.io) grammar of the Phem `.phem` files. A `.phem`
file is a PHP file with markup literals in it (see `docs/syntax.md`). The grammar extends the PHP
grammar of [tree-sitter-php](https://github.com/tree-sitter/tree-sitter-php) 0.24.2, so the PHP
code has the node types of tree-sitter-php. The grammar adds the markup and its Twig code.

Each editor has its own capture names, so each editor has its own queries:

- `queries/neovim/`: highlights, injections, folds and indents for Neovim. nvim-treesitter
  installs them with the parser (`queries` in `install_info`, see `docs/editors.md`).
- `queries/helix/`: highlights, injections and indents for Helix. Copy them to
  `~/.config/helix/runtime/queries/phem/`.
- The queries of Zed are in the Zed extension (`editors/zed/languages/phem/`), because Zed reads
  them from the extension.

The PHP patterns of the queries come from the queries of the Zed PHP extension (Apache-2.0), with
the capture names of each editor. In the three editors, the last pattern that matches a node
wins, so a general pattern comes before a specific pattern.

## Example

```php
<?phem
#[Component]
function TodoList(array $items): Node
{
    return (
        <ul className="todos">
            {% for item in items %}
                <TodoItem item={{ item }} onRemove={{ remove(item) }} />
            {% endfor %}
        </ul>
    );
}
```

The tree of the markup (`npx tree-sitter parse`):

```
(return_statement
  (parenthesized_expression
    (markup_element
      open_tag: (markup_open_tag
        name: (markup_tag_name)
        (markup_attribute
          name: (markup_attribute_name)
          value: (markup_attribute_value (markup_attribute_text))))
      (twig_statement
        name: (twig_tag_name)
        (twig_binary_expression left: (twig_name) right: (twig_name)))
      (markup_self_closing_element
        name: (markup_tag_name)
        (markup_attribute
          name: (markup_attribute_name)
          value: (twig_output (twig_name)))
        (markup_attribute
          name: (markup_attribute_name)
          value: (twig_output
            (twig_call_expression
              function: (twig_name)
              arguments: (twig_arguments (twig_name))))))
      (twig_statement
        name: (twig_tag_name))
      close_tag: (markup_close_tag
        name: (markup_tag_name)))))
```

## Node types

The markup:

- `markup_element`: an element with an `open_tag` (`markup_open_tag`) and a `close_tag`
  (`markup_close_tag`). Each tag has a `name` (`markup_tag_name`).
- `markup_self_closing_element`: `<Card />`, with a `name`.
- `markup_raw_element`: `<script>` and `<style>`. Their content is one `markup_raw_text`, up to
  their own closing tag, with the same case (`</script` ends only a `<script>`).
- `markup_fragment`: `<>...</>`.
- `markup_tag_name`: a lowercase name is an HTML element. A capitalized name (`Card`), a qualified
  name (`Ui\Card`, `\App\Ui\Card`) or a slot tag (`Card.footer`) is a component.
- `markup_attribute`: a `name` (`markup_attribute_name`) and an optional `value`: a
  `markup_attribute_value` (quoted, with `markup_attribute_text` and `twig_output` parts, or
  unquoted) or a `twig_output`. A spread (`{{ ...props }}`) is a `twig_output` in the tag.
- `markup_text`, `html_comment`.

The Twig code:

- `twig_output` (`{{ }}`), `twig_statement` (`{% %}`, with a `name`: `twig_tag_name`) and
  `twig_comment` (`{# #}`). A block tag and its end tag (`{% for %}`, `{% endfor %}`) are two
  `twig_statement` nodes, so a tag of an extension (`{% trans %}`) parses like a core tag.
- `twig_verbatim`: `{% verbatim %}...{% endverbatim %}`. Its content is one `twig_verbatim_text`.
- The expressions: `twig_name`, `twig_string`, `twig_number`, `twig_array`, `twig_hash`
  (`twig_pair`), `twig_member_expression` (`twig_property`), `twig_subscript_expression`,
  `twig_call_expression` and `twig_filter_expression` (`twig_filter_name`, with
  `twig_arguments`), `twig_unary_expression`, `twig_binary_expression`,
  `twig_test_expression` (`twig_test`, `twig_test_name`), `twig_conditional_expression`,
  `twig_arrow_function`, `twig_spread`, `twig_named_argument` and
  `twig_parenthesized_expression`.
- A markup literal is a Twig expression too: `{{ ok ? <b>Yes</b> : <i>No</i> }}`.

The parser checks only the shape of the code. `phemc` reports the other errors: for example a tag
that does not match its open tag, a void element that is not self-closed, or a Twig block in one
branch of an element.

## Files

- `grammar.js`: the grammar.
- `src/scanner.c`: the external scanner. It reads `markup_text`, because a text can contain `#`,
  `//` and a single `{`. It also reads `markup_raw_text` and `twig_verbatim_text`. It calls the scanner of tree-sitter-php
  (`src/php_scanner.h`, MIT, see `src/php_scanner.LICENSE`) for the PHP tokens.
- `src/parser.c`, `src/grammar.json`, `src/node-types.json`: the parser that
  `tree-sitter generate` writes. Commit them: the editors build the parser from `src/`.
- `queries/`: the queries of Neovim and Helix.
- `test/corpus/`: the corpus tests.

## Development

Install the tree-sitter CLI and tree-sitter-php, then generate the parser after each change of
`grammar.js`:

```sh
cd editors/tree-sitter-phem
npm ci
npx tree-sitter generate
npx tree-sitter parse path/to/file.phem
```

After a change of the markup syntax in `compiler/crates/phemc-syntax`, change the grammar too.

## Tests

`make test-grammar` runs the tests in Docker (`bin/test`). `make test` runs them too, and so does the
Grammar workflow (`.github/workflows/grammar.yaml`):

- The parser in `src/` is the parser of `grammar.js`.
- The corpus tests in `test/corpus/` pass. To add a test, add the code to a file in
  `test/corpus/`, run `npx tree-sitter test --update`, and read the new tree before you commit
  it.
- Each valid `.phem` file of the repository parses without an `ERROR` or a `MISSING` node. The
  fixtures in `compiler/crates/phemc-codegen/tests/fixtures/errors/` are not valid on purpose,
  so the test skips them.
- The queries of Zed, Neovim and Helix use only the node types of the grammar. The test runs them on `test/fixtures/queries.phem`, which has each kind of node
  of the markup.
