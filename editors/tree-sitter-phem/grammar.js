/**
 * The Tree-sitter grammar of the Phem `.phem` files.
 *
 * A `.phem` file is a PHP file with markup literals in it. The grammar extends the PHP grammar of
 * tree-sitter-php: the open tag is `<?phem`, and a markup literal is a PHP expression. The text
 * and the attribute values of the markup are Twig, and a Twig expression can contain markup
 * again (`{{ ok ? <b>Yes</b> : <i>No</i> }}`). See docs/syntax.md.
 *
 * The external scanner (src/scanner.c) reads the text of the markup and the raw text of
 * `<script>` and `<style>`, because a text can contain `#`, `//` and a single `{`.
 *
 * @license MIT
 */

/// <reference types="tree-sitter-cli/dsl" />


const PHP = require('tree-sitter-php/php/grammar');

// The Twig operator precedence (Twig 3).
const TWIG = {
  ARROW: 0,
  CONDITIONAL: 1,
  OR: 10,
  XOR: 12,
  AND: 15,
  B_OR: 16,
  B_XOR: 17,
  B_AND: 18,
  COMPARE: 20,
  RANGE: 25,
  ADD: 30,
  CONCAT: 40,
  MULTIPLY: 60,
  NOT: 50,
  TEST: 100,
  POWER: 200,
  COALESCE: 300,
  UNARY: 500,
  FILTER: 600,
  CALL: 700,
  MEMBER: 800,
};

module.exports = grammar(PHP, {
  name: 'phem',

  externals: ($, previous) => previous.concat([
    $.markup_text,
    $._markup_script_text,
    $._markup_style_text,
    $._twig_verbatim_text,
  ]),

  conflicts: ($, previous) => previous.concat([
    [$.twig_arrow_parameters, $._twig_primary],
    [$.twig_test],
  ]),

  rules: {
    // A .phem file opens PHP only with `<?phem` (E006 for another open tag).
    php_tag: _ => /<\?phem/,

    primary_expression: ($, previous) => choice(
      previous,
      $._markup,
    ),

    // Markup.

    _markup: $ => choice(
      $.markup_element,
      $.markup_self_closing_element,
      $.markup_raw_element,
      $.markup_fragment,
    ),

    markup_element: $ => seq(
      field('open_tag', $.markup_open_tag),
      repeat($._markup_child),
      field('close_tag', $.markup_close_tag),
    ),

    markup_open_tag: $ => seq(
      '<',
      field('name', $.markup_tag_name),
      repeat($._markup_attribute),
      '>',
    ),

    markup_close_tag: $ => seq(
      '</',
      field('name', $.markup_tag_name),
      '>',
    ),

    // `<script>` and `<style>` can be self-closed too: `<script src="/app.js" />`.
    markup_self_closing_element: $ => seq(
      '<',
      field('name', choice(
        $.markup_tag_name,
        alias($._markup_script_tag_name, $.markup_tag_name),
        alias($._markup_style_tag_name, $.markup_tag_name),
      )),
      repeat($._markup_attribute),
      '/>',
    ),

    // `<script>` and `<style>` keep their content as written, up to their own closing tag.
    markup_raw_element: $ => choice(
      rawElement($, $._markup_script_open_tag, $._markup_script_text, $._markup_script_close_tag),
      rawElement($, $._markup_style_open_tag, $._markup_style_text, $._markup_style_close_tag),
    ),

    _markup_script_open_tag: $ => rawOpenTag($, $._markup_script_tag_name),
    _markup_script_close_tag: $ => rawCloseTag($, $._markup_script_tag_name),
    _markup_style_open_tag: $ => rawOpenTag($, $._markup_style_tag_name),
    _markup_style_close_tag: $ => rawCloseTag($, $._markup_style_tag_name),

    markup_fragment: $ => seq(
      '<>',
      repeat($._markup_child),
      '</>',
    ),

    // A lowercase name is an HTML element. A capitalized name (`Card`), a qualified name
    // (`Ui\Card`, `\App\Ui\Card`) or a slot tag (`Card.footer`) is a component.
    markup_tag_name: _ => /\\?[A-Za-z][A-Za-z0-9_\-.:\\\u0080-\uffff]*/,

    _markup_script_tag_name: _ => token(prec(1, 'script')),

    _markup_style_tag_name: _ => token(prec(1, 'style')),

    _markup_child: $ => choice(
      $.markup_text,
      $._markup,
      $.html_comment,
      $.twig_output,
      $.twig_statement,
      $.twig_verbatim,
      $.twig_comment,
    ),

    html_comment: _ => token(seq('<!--', /[^-]*-+([^->][^-]*-+)*/, '>')),

    _markup_attribute: $ => choice(
      $.markup_attribute,
      // A spread: `{{ ...props }}`.
      $.twig_output,
    ),

    markup_attribute: $ => seq(
      field('name', $.markup_attribute_name),
      optional(seq(
        '=',
        field('value', choice(
          $.markup_attribute_value,
          $.twig_output,
          alias($._markup_unquoted_value, $.markup_attribute_value),
        )),
      )),
    ),

    markup_attribute_name: _ => /[^\s=>"'{}\/<]+/,

    markup_attribute_value: $ => choice(
      seq(
        '"',
        repeat(choice(
          alias(token.immediate(prec(1, /[^"{]+/)), $.markup_attribute_text),
          alias(token.immediate('{'), $.markup_attribute_text),
          $.twig_output,
        )),
        '"',
      ),
      seq(
        '\'',
        repeat(choice(
          alias(token.immediate(prec(1, /[^'{]+/)), $.markup_attribute_text),
          alias(token.immediate('{'), $.markup_attribute_text),
          $.twig_output,
        )),
        '\'',
      ),
    ),

    // The compiler ends an unquoted value at a whitespace, at `>` and at `/>`.
    _markup_unquoted_value: _ => token(prec(1, /([^\s>"'{\/]|\{[^{\s>]|\/+[^\s>\/])([^\s>\/]|\/+[^\s>\/])*/)),

    // Twig.

    twig_output: $ => seq(
      choice('{{', '{{-', '{{~'),
      optional($._twig_expression),
      choice('}}', '-}}', '~}}'),
    ),

    // `{% name arguments %}`. A block tag and its end tag are two statements, so a tag of an
    // extension (`{% trans %}`) parses like a core tag.
    twig_statement: $ => seq(
      choice('{%', '{%-', '{%~'),
      field('name', twigWord($, $.twig_tag_name)),
      repeat(choice(
        $._twig_expression,
        ',',
        '=',
      )),
      choice('%}', '-%}', '~%}'),
    ),

    // `{% verbatim %}...{% endverbatim %}` keeps its content as written.
    twig_verbatim: $ => seq(
      choice('{%', '{%-', '{%~'),
      field('name', alias('verbatim', $.twig_tag_name)),
      choice('%}', '-%}', '~%}'),
      optional(alias($._twig_verbatim_text, $.twig_verbatim_text)),
      choice('{%', '{%-', '{%~'),
      field('end', alias('endverbatim', $.twig_tag_name)),
      choice('%}', '-%}', '~%}'),
    ),

    twig_comment: _ => token(seq('{#', /[^#]*#+([^}#][^#]*#+)*/, '}')),

    _twig_expression: $ => choice(
      $._twig_primary,
      $.twig_unary_expression,
      $.twig_binary_expression,
      $.twig_test_expression,
      $.twig_conditional_expression,
      $.twig_arrow_function,
      $.twig_spread,
    ),

    _twig_primary: $ => choice(
      twigWord($, $.twig_name),
      $.twig_string,
      $.twig_number,
      $.twig_array,
      $.twig_hash,
      $.twig_parenthesized_expression,
      $.twig_member_expression,
      $.twig_subscript_expression,
      $.twig_call_expression,
      $.twig_filter_expression,
      $._markup,
    ),

    // A double-quoted string can contain an interpolation, with strings in it: `"a #{"b"} c"`.
    twig_string: _ => token(prec(1, choice(
      /'([^'\\]|\\.)*'/,
      /"([^"\\#]|\\.|#|#\{([^}"']|"([^"\\]|\\.)*"|'([^'\\]|\\.)*')*\})*"/,
    ))),

    twig_number: _ => token(prec(1, /\d[\d_]*(\.\d[\d_]*)?([eE][+-]?\d+)?/)),

    twig_array: $ => seq(
      '[',
      commaSep($._twig_expression),
      optional(','),
      ']',
    ),

    twig_hash: $ => seq(
      '{',
      commaSep(choice($.twig_pair, $.twig_spread, twigWord($, $.twig_name))),
      optional(','),
      '}',
    ),

    twig_pair: $ => seq(
      field('key', choice(
        twigWord($, $.twig_name),
        $.twig_string,
        $.twig_number,
        $.twig_parenthesized_expression,
      )),
      ':',
      field('value', $._twig_expression),
    ),

    twig_parenthesized_expression: $ => seq('(', $._twig_expression, ')'),

    twig_member_expression: $ => prec(TWIG.MEMBER, seq(
      field('object', $._twig_primary),
      choice('.', '?.'),
      field('property', choice(twigWord($, $.twig_property), $.twig_number)),
    )),

    twig_subscript_expression: $ => prec(TWIG.MEMBER, seq(
      field('object', $._twig_primary),
      '[',
      choice(
        field('index', $._twig_expression),
        seq(optional($._twig_expression), ':', optional($._twig_expression)),
      ),
      ']',
    )),

    twig_call_expression: $ => prec(TWIG.CALL, seq(
      field('function', $._twig_primary),
      field('arguments', $.twig_arguments),
    )),

    // The arguments belong to the filter: `a|join(', ')` is not a call of `a|join`.
    twig_filter_expression: $ => choice(
      prec.left(TWIG.FILTER, seq(
        field('value', $._twig_primary),
        '|',
        field('filter', twigWord($, $.twig_filter_name)),
      )),
      prec.left(TWIG.CALL + 1, seq(
        field('value', $._twig_primary),
        '|',
        field('filter', twigWord($, $.twig_filter_name)),
        field('arguments', $.twig_arguments),
      )),
    ),

    twig_arguments: $ => seq(
      '(',
      commaSep(choice($._twig_expression, $.twig_named_argument)),
      optional(','),
      ')',
    ),

    twig_named_argument: $ => seq(
      field('name', twigWord($, $.twig_name)),
      choice(':', '='),
      field('value', $._twig_expression),
    ),

    twig_spread: $ => prec(TWIG.UNARY, seq('...', $._twig_expression)),

    twig_unary_expression: $ => choice(
      prec(TWIG.NOT, seq(field('operator', 'not'), field('argument', $._twig_expression))),
      prec(TWIG.UNARY, seq(field('operator', choice('-', '+')), field('argument', $._twig_expression))),
    ),

    twig_binary_expression: $ => {
      const table = [
        [prec.left, TWIG.OR, 'or'],
        [prec.left, TWIG.XOR, 'xor'],
        [prec.left, TWIG.AND, 'and'],
        [prec.left, TWIG.B_OR, 'b-or'],
        [prec.left, TWIG.B_XOR, 'b-xor'],
        [prec.left, TWIG.B_AND, 'b-and'],
        [prec.left, TWIG.COMPARE, choice(
          '==', '!=', '===', '!==', '<', '>', '<=', '>=', '<=>',
          'in', seq('not', 'in'), 'matches', seq('starts', 'with'), seq('ends', 'with'),
          seq('has', 'some'), seq('has', 'every'),
        )],
        [prec.left, TWIG.RANGE, '..'],
        [prec.left, TWIG.ADD, choice('+', '-')],
        [prec.left, TWIG.CONCAT, '~'],
        [prec.left, TWIG.MULTIPLY, choice('*', '/', token(prec(1, '//')), '%')],
        [prec.right, TWIG.POWER, '**'],
        [prec.right, TWIG.COALESCE, '??'],
      ];

      return choice(...table.map(([fn, precedence, operator]) => fn(precedence, seq(
        field('left', $._twig_expression),
        field('operator', operator),
        field('right', $._twig_expression),
      ))));
    },

    // `x is defined`, `x is not same as(y)`, `x is divisible by(3)`.
    twig_test_expression: $ => prec.left(TWIG.TEST, seq(
      field('value', $._twig_expression),
      'is',
      optional('not'),
      field('test', $.twig_test),
    )),

    twig_test: $ => seq(
      twigWord($, $.twig_test_name),
      optional(twigWord($, $.twig_test_name)),
      optional(field('arguments', $.twig_arguments)),
    ),

    twig_conditional_expression: $ => prec.right(TWIG.CONDITIONAL, seq(
      field('condition', $._twig_expression),
      choice(
        seq('?', field('consequence', $._twig_expression), optional(seq(':', field('alternative', $._twig_expression)))),
        seq('?:', field('alternative', $._twig_expression)),
      ),
    )),

    twig_arrow_function: $ => prec.right(TWIG.ARROW, seq(
      field('parameters', choice(twigWord($, $.twig_name), $.twig_arrow_parameters)),
      '=>',
      field('body', $._twig_expression),
    )),

    twig_arrow_parameters: $ => seq(
      '(',
      commaSep(twigWord($, $.twig_name)),
      ')',
    ),
  },
});

/**
 * @param {Rule} rule
 *
 * @returns {ChoiceRule}
 */
function commaSep(rule) {
  return optional(seq(rule, repeat(seq(',', rule))));
}

/**
 * An element whose content is one raw text token, up to its own closing tag.
 *
 * @param {GrammarSymbols<string>} $
 * @param {RuleOrLiteral} open
 * @param {RuleOrLiteral} text
 * @param {RuleOrLiteral} close
 *
 * @returns {SeqRule}
 */
function rawElement($, open, text, close) {
  return seq(
    field('open_tag', alias(open, $.markup_open_tag)),
    optional(alias(text, $.markup_raw_text)),
    field('close_tag', alias(close, $.markup_close_tag)),
  );
}

/**
 * @param {GrammarSymbols<string>} $
 * @param {RuleOrLiteral} name
 *
 * @returns {SeqRule}
 */
function rawOpenTag($, name) {
  return seq('<', field('name', alias(name, $.markup_tag_name)), repeat($._markup_attribute), '>');
}

/**
 * @param {GrammarSymbols<string>} $
 * @param {RuleOrLiteral} name
 *
 * @returns {SeqRule}
 */
function rawCloseTag($, name) {
  return seq('</', field('name', alias(name, $.markup_tag_name)), '>');
}

/**
 * A Twig name. A PHP keyword is a valid Twig name (`{{ item.class }}`).
 *
 * @param {GrammarSymbols<string>} $
 * @param {RuleOrLiteral} name
 *
 * @returns {AliasRule}
 */
function twigWord($, name) {
  return alias(reserved('nothing', $.name), name);
}
