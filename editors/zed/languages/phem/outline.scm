; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

(class_declaration
  "class" @context
  name: (name) @name) @item

(function_definition
  "function" @context
  name: (_) @name) @item

(method_declaration
  "function" @context
  name: (_) @name) @item

(interface_declaration
  "interface" @context
  name: (_) @name) @item

(enum_declaration
  "enum" @context
  name: (_) @name) @item

(trait_declaration
  "trait" @context
  name: (_) @name) @item

; Add support for Pest runnable
(function_call_expression
  function: (_) @context
  (#any-of? @context "it" "test" "describe")
  arguments: (arguments
    .
    (argument
      [
        (encapsed_string
          (string_content) @name)
        (string
          (string_content) @name)
      ]))) @item

(comment) @annotation

(property_declaration
  (property_element
    name: (variable_name) @name)) @item
