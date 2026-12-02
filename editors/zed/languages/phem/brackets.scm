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
