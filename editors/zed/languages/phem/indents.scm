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
