; Based on the PHP extension for Zed (https://github.com/zed-extensions/php),
; Copyright 2022 - 2025 Zed Industries, Inc., Apache License 2.0 (https://www.apache.org/licenses/LICENSE-2.0).
; Changed for the Phem language.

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
