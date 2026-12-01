package phem.intellij

import com.intellij.codeInsight.editorActions.TypedHandlerDelegate
import com.intellij.openapi.application.ApplicationManager
import com.intellij.openapi.application.ModalityState
import com.intellij.openapi.command.WriteCommandAction
import com.intellij.openapi.editor.Editor
import com.intellij.openapi.project.Project
import com.intellij.platform.lsp.api.LspClientManager
import com.intellij.psi.PsiFile
import org.eclipse.lsp4j.Position
import org.eclipse.lsp4j.TextDocumentPositionParams

/**
 * Adds the closing tag after the user types the `>` of an open tag: `<div>` becomes
 * `<div>|</div>`. The server finds the tag (the `phem/closingTag` request). It gives nothing in
 * PHP code (`->`), in Twig code, in an attribute value, and after a void element.
 *
 * The request runs on a background thread. The handler inserts the tag only when the document
 * and the caret did not change in the meantime.
 */
class PhemClosingTagHandler : TypedHandlerDelegate() {
    override fun charTyped(c: Char, project: Project, editor: Editor, file: PsiFile): Result {
        val virtualFile = file.virtualFile
        if (c != '>' || virtualFile == null || !PhemPlugin.isPhemFile(virtualFile)) {
            return Result.CONTINUE
        }

        if (!PhemSettings.getInstance().autoClosingTags || editor.caretModel.caretCount != 1) {
            return Result.CONTINUE
        }

        val client = LspClientManager.getInstance(project)
            .getClients(PhemLspIntegrationProvider::class.java)
            .firstOrNull()
            ?: return Result.CONTINUE

        // The LSP character counts UTF-16 code units, as the offsets of the IDE.
        val document = editor.document
        val offset = editor.caretModel.offset
        val stamp = document.modificationStamp
        val line = document.getLineNumber(offset)
        val params = TextDocumentPositionParams(
            client.getDocumentIdentifier(virtualFile),
            Position(line, offset - document.getLineStartOffset(line)),
        )

        ApplicationManager.getApplication().executeOnPooledThread {
            val tag = try {
                client.sendRequestSync(TIMEOUT_MS) { (it as PhemLanguageServer).closingTag(params) }
            } catch (e: Exception) {
                null
            }

            if (tag.isNullOrEmpty()) {
                return@executeOnPooledThread
            }

            ApplicationManager.getApplication().invokeLater({
                // The user closed the editor while the server answered.
                if (editor.isDisposed) {
                    return@invokeLater
                }

                // The user typed more while the server answered: the offset is not the caret any more.
                val unchanged = document.modificationStamp == stamp &&
                    editor.caretModel.caretCount == 1 &&
                    editor.caretModel.offset == offset &&
                    !editor.selectionModel.hasSelection()
                if (!unchanged) {
                    return@invokeLater
                }

                WriteCommandAction.runWriteCommandAction(project, "Add Closing Tag", null, {
                    document.insertString(offset, tag)
                    editor.caretModel.moveToOffset(offset)
                }, file)
            }, ModalityState.defaultModalityState(), project.disposed)
        }

        return Result.CONTINUE
    }

    private companion object {
        const val TIMEOUT_MS = 2000
    }
}
