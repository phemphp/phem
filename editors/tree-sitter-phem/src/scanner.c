// The external scanner of tree-sitter-phem: the scanner of tree-sitter-php (php_scanner.h, MIT,
// see php_scanner.LICENSE) and two tokens of the markup.
//
// - MARKUP_TEXT: the text between the children of an element. It ends before a tag (`<` and a
//   letter, `/`, `>` or `!--`), and before a Twig region (`{{`, `{%`, `{#`). A single `{`, a `#` or
//   a `//` is text. The whitespace at the start and at the end is not part of the token.
// - MARKUP_SCRIPT_TEXT, MARKUP_STYLE_TEXT: the content of `<script>` and `<style>`, up to their
//   own closing tag (`</script`, `</style`), with the same case, as the compiler does.
// - TWIG_VERBATIM_TEXT: the content of `{% verbatim %}`, up to `{% endverbatim %}`.

#include "php_scanner.h"

// The order of the externals in grammar.js: the PHP tokens, then these.
enum PhemTokenType {
    MARKUP_TEXT = SENTINEL_ERROR + 1,
    MARKUP_SCRIPT_TEXT,
    MARKUP_STYLE_TEXT,
    TWIG_VERBATIM_TEXT,
};

static inline bool is_tag_start(int32_t c) {
    return (c >= 'a' && c <= 'z') || (c >= 'A' && c <= 'Z') || c == '/' || c == '>' || c == '\\';
}

static bool scan_markup_text(TSLexer *lexer) {
    while (iswspace(lexer->lookahead)) {
        skip(lexer);
    }

    bool has_content = false;

    while (!lexer->eof(lexer)) {
        int32_t c = lexer->lookahead;

        if (c == '<') {
            advance(lexer);

            if (is_tag_start(lexer->lookahead)) {
                break;
            }

            // `<!--` starts an HTML comment, and `<!DOCTYPE html>` is text.
            if (lexer->lookahead == '!') {
                advance(lexer);

                if (lexer->lookahead == '-') {
                    break;
                }
            }

            has_content = true;
            lexer->mark_end(lexer);
            continue;
        }

        if (c == '{') {
            advance(lexer);

            if (lexer->lookahead == '{' || lexer->lookahead == '%' || lexer->lookahead == '#') {
                break;
            }

            has_content = true;
            lexer->mark_end(lexer);
            continue;
        }

        advance(lexer);

        if (!iswspace(c)) {
            has_content = true;
            lexer->mark_end(lexer);
        }
    }

    lexer->result_symbol = MARKUP_TEXT;

    return has_content;
}

// Consumes `word` when it comes next. It stops at the first character that does not match.
static bool scan_word(TSLexer *lexer, const char *word) {
    for (const char *p = word; *p; p++) {
        if (lexer->lookahead != *p) {
            return false;
        }

        advance(lexer);
    }

    return true;
}

// The content up to `</name`. The characters of a partial match are content.
static bool scan_markup_raw_text(TSLexer *lexer, const char *name, enum PhemTokenType symbol) {
    bool has_content = false;

    while (!lexer->eof(lexer)) {
        if (lexer->lookahead == '<') {
            advance(lexer);

            if (lexer->lookahead == '/') {
                advance(lexer);

                if (scan_word(lexer, name)) {
                    break;
                }
            }

            has_content = true;
            lexer->mark_end(lexer);
            continue;
        }

        advance(lexer);
        has_content = true;
        lexer->mark_end(lexer);
    }

    lexer->result_symbol = symbol;

    return has_content;
}

// The content up to `{% endverbatim`, with an optional `-` or `~` and whitespace after `{%`.
static bool scan_twig_verbatim_text(TSLexer *lexer) {
    bool has_content = false;

    while (!lexer->eof(lexer)) {
        if (lexer->lookahead == '{') {
            advance(lexer);

            if (lexer->lookahead == '%') {
                advance(lexer);

                if (lexer->lookahead == '-' || lexer->lookahead == '~') {
                    advance(lexer);
                }

                while (iswspace(lexer->lookahead)) {
                    advance(lexer);
                }

                if (scan_word(lexer, "endverbatim") && !iswalnum(lexer->lookahead) && lexer->lookahead != '_') {
                    break;
                }
            }

            has_content = true;
            lexer->mark_end(lexer);
            continue;
        }

        advance(lexer);
        has_content = true;
        lexer->mark_end(lexer);
    }

    lexer->result_symbol = TWIG_VERBATIM_TEXT;

    return has_content;
}

void *tree_sitter_phem_external_scanner_create() {
    return external_scanner_create();
}

unsigned tree_sitter_phem_external_scanner_serialize(void *payload, char *buffer) {
    return external_scanner_serialize(payload, buffer);
}

void tree_sitter_phem_external_scanner_deserialize(void *payload, const char *buffer, unsigned length) {
    external_scanner_deserialize(payload, buffer, length);
}

bool tree_sitter_phem_external_scanner_scan(void *payload, TSLexer *lexer, const bool *valid_symbols) {
    if (valid_symbols[SENTINEL_ERROR]) {
        return false;
    }

    if (valid_symbols[MARKUP_SCRIPT_TEXT]) {
        lexer->mark_end(lexer);

        return scan_markup_raw_text(lexer, "script", MARKUP_SCRIPT_TEXT);
    }

    if (valid_symbols[MARKUP_STYLE_TEXT]) {
        lexer->mark_end(lexer);

        return scan_markup_raw_text(lexer, "style", MARKUP_STYLE_TEXT);
    }

    if (valid_symbols[TWIG_VERBATIM_TEXT]) {
        lexer->mark_end(lexer);

        return scan_twig_verbatim_text(lexer);
    }

    if (valid_symbols[MARKUP_TEXT]) {
        lexer->mark_end(lexer);

        return scan_markup_text(lexer);
    }

    return external_scanner_scan(payload, lexer, valid_symbols);
}

void tree_sitter_phem_external_scanner_destroy(void *payload) {
    external_scanner_destroy(payload);
}
