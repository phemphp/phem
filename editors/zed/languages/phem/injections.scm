((text) @injection.content
  (#set! injection.language "html")
  (#set! injection.combined))

((heredoc_body)
  (heredoc_end) @injection.language) @injection.content

((nowdoc_body)
  (heredoc_end) @injection.language) @injection.content
