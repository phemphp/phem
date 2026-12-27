; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

(_
  "{"
  "}" @end) @indent

(array_creation_expression
  "]" @end) @indent

(array_creation_expression
  ")" @end) @indent

(markup_open_tag
  ">" @end) @indent

(markup_self_closing_element
  "/>" @end) @indent

(markup_element
  (markup_open_tag) @start
  (markup_close_tag)? @end) @indent

(markup_fragment
  "</>" @end) @indent
