; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

(comment) @comment.inclusive

[
  (string)
  (encapsed_string)
] @string

; The markup: the text and the attribute values are not PHP code.
[
  (markup_element)
  (markup_fragment)
] @element

(markup_attribute_value) @string
