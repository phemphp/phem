; The text before `<?phem` is HTML.
((text) @injection.content
  (#set! injection.language "html")
  (#set! injection.combined))

((heredoc_body)
  (heredoc_end) @injection.language) @injection.content

((nowdoc_body)
  (heredoc_end) @injection.language) @injection.content

; The content of `<script>` and `<style>`.
(markup_raw_element
  (markup_open_tag
    name: (markup_tag_name) @_name)
  (markup_raw_text) @injection.content
  (#eq? @_name "script")
  (#set! injection.language "javascript"))

(markup_raw_element
  (markup_open_tag
    name: (markup_tag_name) @_name)
  (markup_raw_text) @injection.content
  (#eq? @_name "style")
  (#set! injection.language "css"))
