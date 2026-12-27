; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

("{" @open
  "}" @close)

("(" @open
  ")" @close)

("[" @open
  "]" @close)

("\"" @open
  "\"" @close)

(("<" @open
  ">" @close)
  (#set! rainbow.exclude))

(("<" @open
  "/>" @close)
  (#set! rainbow.exclude))

(("</" @open
  ">" @close)
  (#set! rainbow.exclude))

(("<>" @open
  "</>" @close)
  (#set! rainbow.exclude))

(("{{" @open
  "}}" @close)
  (#set! rainbow.exclude))

(("{%" @open
  "%}" @close)
  (#set! rainbow.exclude))

((markup_element
  (markup_open_tag) @open
  (markup_close_tag) @close)
  (#set! newline.only)
  (#set! rainbow.exclude))
