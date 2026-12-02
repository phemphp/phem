; The indentation of nvim-treesitter (experimental in Neovim).
[
  (compound_statement)
  (declaration_list)
  (enum_declaration_list)
  (switch_block)
  (match_block)
  (arguments)
  (formal_parameters)
  (array_creation_expression)
  (parenthesized_expression)
  (markup_element)
  (markup_fragment)
] @indent.begin

[
  "}"
  ")"
  "]"
  (markup_close_tag)
  "</>"
] @indent.branch @indent.end

(comment) @indent.auto
