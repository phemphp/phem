; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

(function_definition
  body: (_
    "{"
    (_)* @function.inside
    "}")) @function.around

(method_declaration
  body: (_
    "{"
    (_)* @function.inside
    "}")) @function.around

(method_declaration) @function.around

(class_declaration
  body: (_
    "{"
    (_)* @class.inside
    "}")) @class.around

(interface_declaration
  body: (_
    "{"
    (_)* @class.inside
    "}")) @class.around

(trait_declaration
  body: (_
    "{"
    (_)* @class.inside
    "}")) @class.around

(enum_declaration
  body: (_
    "{"
    (_)* @class.inside
    "}")) @class.around

(namespace_definition
  body: (_
    "{"
    (_)* @class.inside
    "}")) @class.around

(comment)+ @comment.around
