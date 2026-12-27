; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

(php_tag) @tag

(php_end_tag) @tag

; Types
(primitive_type) @type.builtin

(cast_type) @type.builtin

(named_type
  (name) @type) @type

(named_type
  (qualified_name) @type) @type

; Named arguments (PHP 8+)
(argument
  name: (name) @variable.parameter)

; Functions
(array_creation_expression
  "array" @function.builtin)

(list_literal
  "list" @function.builtin)

(method_declaration
  name: (name) @function.method)

(function_call_expression
  function: [
    (qualified_name
      (name))
    (name)
  ] @function)

(scoped_call_expression
  name: (name) @function)

(member_call_expression
  name: (name) @function.method)

(nullsafe_member_call_expression
  name: (name) @function.method)

(function_definition
  name: (name) @function)

; Member
(property_element
  (variable_name) @property)

(member_access_expression
  name: (variable_name
    (name)) @property)

(member_access_expression
  name: (name) @property)

(nullsafe_member_access_expression
  name: (variable_name
    (name)) @property)

(nullsafe_member_access_expression
  name: (name) @property)

; Class constant access (e.g., Class::CONSTANT)
(class_constant_access_expression
  (_)
  (name) @constant)

; Special classes
(relative_scope) @constructor

((object_creation_expression
  (name) @constructor)
  (#any-of? @constructor "self" "parent"))

((binary_expression
  operator: "instanceof"
  right: (name) @constructor)
  (#any-of? @constructor "self" "parent"))

; Variables
((name) @constructor
  (#match? @constructor "^[A-Z]"))

((name) @constant
  (#match? @constant "^_?[A-Z][A-Z\\d_]+$"))

((name) @constant.builtin
  (#match? @constant.builtin "^__[A-Z][A-Z\d_]+__$"))

((name) @variable.builtin
  (#eq? @variable.builtin "this"))

(variable_name) @variable

; Basic tokens
[
  (string)
  (string_content)
  (encapsed_string)
  (heredoc)
  (heredoc_body)
  (nowdoc_body)
] @string

(boolean) @constant.builtin

(null) @constant.builtin

(integer) @number

(float) @number

(comment) @comment

; Operators
[
  "="
  "+="
  "-="
  "*="
  "/="
  "%="
  "**="
  ".="
  "??="
  "&="
  "|="
  "^="
  "<<="
  ">>="
  "+"
  "-"
  "*"
  "/"
  "%"
  "**"
  "."
  "=="
  "!="
  "==="
  "!=="
  "<"
  ">"
  "<="
  ">="
  "<=>"
  "&&"
  "||"
  "!"
  "??"
  "?"
  ":"
  "&"
  "|"
  "^"
  "~"
  "<<"
  ">>"
  "++"
  "--"
  "@"
  "$"
] @operator

; punctuation
[
  "("
  ")"
  "["
  "]"
  "{"
  "}"
] @punctuation.bracket

; "$" @punctuation.special
; Keywords
"abstract" @keyword

"and" @keyword

"as" @keyword

"break" @keyword

"case" @keyword

"catch" @keyword

"class" @keyword

"clone" @keyword

"const" @keyword

"continue" @keyword

"declare" @keyword

"default" @keyword

"do" @keyword

"echo" @keyword

"else" @keyword

"elseif" @keyword

"enum" @keyword

"enddeclare" @keyword

"endfor" @keyword

"endforeach" @keyword

"endif" @keyword

"endswitch" @keyword

"endwhile" @keyword

"extends" @keyword

"final" @keyword

"readonly" @keyword

"finally" @keyword

"for" @keyword

"foreach" @keyword

"fn" @keyword

"function" @keyword

"global" @keyword

"goto" @keyword

"if" @keyword

"implements" @keyword

"include_once" @keyword

"include" @keyword

"instanceof" @keyword

"insteadof" @keyword

"interface" @keyword

"match" @keyword

"namespace" @keyword

"new" @keyword

"or" @keyword

"print" @keyword

"private" @keyword

"protected" @keyword

"public" @keyword

"readonly" @keyword

"require_once" @keyword

"require" @keyword

"return" @keyword

"static" @keyword

"switch" @keyword

"throw" @keyword

"trait" @keyword

"try" @keyword

"use" @keyword

"while" @keyword

"xor" @keyword

"yield" @keyword

"yield from" @keyword

; Markup. Zed uses the last pattern that matches a node, so the general patterns come first.
(markup_tag_name) @tag

; A capitalized or qualified tag is a component: `<Card>`, `<Ui\Card>`, `<Card.footer>`.
((markup_tag_name) @type
  (#match? @type "^[A-Z\\\\]|\\\\"))

(markup_attribute_name) @attribute

(markup_attribute_value) @string

(markup_attribute
  "=" @punctuation.delimiter)

[
  (html_comment)
  (twig_comment)
] @comment

(markup_open_tag
  [
    "<"
    ">"
  ] @punctuation.bracket)

(markup_close_tag
  [
    "</"
    ">"
  ] @punctuation.bracket)

(markup_self_closing_element
  [
    "<"
    "/>"
  ] @punctuation.bracket)

(markup_fragment
  [
    "<>"
    "</>"
  ] @punctuation.bracket)

; Twig.
[
  "{{"
  "{{-"
  "{{~"
  "}}"
  "-}}"
  "~}}"
  "{%"
  "{%-"
  "{%~"
  "%}"
  "-%}"
  "~%}"
] @punctuation.special

(twig_tag_name) @keyword

(twig_name) @variable

((twig_name) @constant.builtin
  (#any-of? @constant.builtin "true" "false" "null" "none" "TRUE" "FALSE" "NULL" "NONE"))

(twig_property) @property

(twig_string) @string

(twig_number) @number

(twig_verbatim_text) @string

(twig_call_expression
  function: (twig_name) @function)

(twig_filter_name) @function

(twig_test_name) @function

(twig_named_argument
  name: (twig_name) @variable.parameter)

(twig_arrow_function
  parameters: (twig_name) @variable.parameter)

(twig_arrow_parameters
  (twig_name) @variable.parameter)

(twig_pair
  key: (twig_name) @property)

(twig_binary_expression
  operator: _ @operator)

(twig_unary_expression
  operator: _ @operator)

[
  "and"
  "or"
  "xor"
  "not"
  "in"
  "is"
  "matches"
  "starts"
  "ends"
  "with"
  "has"
  "some"
  "every"
  "b-and"
  "b-or"
  "b-xor"
] @keyword.operator

[
  "|"
  "?:"
  "=>"
  "..."
] @operator
