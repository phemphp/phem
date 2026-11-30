package phem.intellij

import org.eclipse.lsp4j.TextDocumentPositionParams
import org.eclipse.lsp4j.jsonrpc.services.JsonRequest
import org.eclipse.lsp4j.services.LanguageServer
import java.util.concurrent.CompletableFuture

/** The custom requests of the Phem language server. */
interface PhemLanguageServer : LanguageServer {
    /**
     * The closing tag to add at a position, after the user types the `>` of an open tag
     * (`"</Card.footer>"`), or null.
     */
    @JsonRequest("phem/closingTag")
    fun closingTag(params: TextDocumentPositionParams): CompletableFuture<String?>

    /**
     * The compiled files of a `.phem` file: its PHP file, and its Twig templates with the template
     * of the markup at the position. The server refuses the request when the file has no build
     * output: the message of the error says to run `phemc build`.
     */
    @JsonRequest("phem/compiledFiles")
    fun compiledFiles(params: TextDocumentPositionParams): CompletableFuture<CompiledFiles>
}

/** The answer of `phem/compiledFiles`. The lines start at 0. */
data class CompiledFiles(val php: CompiledPhp? = null, val templates: List<CompiledTemplate> = emptyList())

/** The compiled PHP file, at the line of the position: it keeps the line numbers of the `.phem` file. */
data class CompiledPhp(val uri: String = "", val line: Int = 0)

/** A Twig template: `line` is the line of its markup in the `.phem` file. */
data class CompiledTemplate(val uri: String = "", val name: String = "", val line: Int = 0, val current: Boolean = false)
