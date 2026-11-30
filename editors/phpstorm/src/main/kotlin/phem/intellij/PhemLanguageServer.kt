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
}
