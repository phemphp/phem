package phem.intellij

import com.intellij.codeInsight.hint.HintManager
import com.intellij.openapi.actionSystem.ActionUpdateThread
import com.intellij.openapi.actionSystem.AnAction
import com.intellij.openapi.actionSystem.AnActionEvent
import com.intellij.openapi.actionSystem.CommonDataKeys
import com.intellij.openapi.application.ApplicationManager
import com.intellij.openapi.application.ModalityState
import com.intellij.openapi.editor.Editor
import com.intellij.openapi.fileEditor.OpenFileDescriptor
import com.intellij.openapi.project.Project
import com.intellij.openapi.ui.popup.JBPopupFactory
import com.intellij.openapi.vfs.LocalFileSystem
import com.intellij.openapi.vfs.VirtualFile
import com.intellij.platform.lsp.api.LspClientManager
import com.intellij.ui.SimpleListCellRenderer
import org.eclipse.lsp4j.Position
import org.eclipse.lsp4j.TextDocumentPositionParams
import org.eclipse.lsp4j.jsonrpc.ResponseErrorException
import java.net.URI
import java.nio.file.Path
import javax.swing.JList

/**
 * Opens a compiled file of the `.phem` file of the editor, in the build directory of
 * `phemc build`. The server finds the files (the `phem/compiledFiles` request). The request runs
 * on a background thread, and the action opens the file on the UI thread.
 */
abstract class PhemOpenCompiledAction : AnAction() {
    override fun getActionUpdateThread(): ActionUpdateThread = ActionUpdateThread.BGT

    override fun update(e: AnActionEvent) {
        val file = e.getData(CommonDataKeys.VIRTUAL_FILE)
        e.presentation.isEnabledAndVisible = e.project != null && e.getData(CommonDataKeys.EDITOR) != null && file != null && PhemPlugin.isPhemFile(file)
    }

    override fun actionPerformed(e: AnActionEvent) {
        val project = e.project ?: return
        val editor = e.getData(CommonDataKeys.EDITOR) ?: return
        val file = e.getData(CommonDataKeys.VIRTUAL_FILE) ?: return
        val client = LspClientManager.getInstance(project).getClients(PhemLspIntegrationProvider::class.java).firstOrNull()
        if (client == null) {
            HintManager.getInstance().showErrorHint(editor, "The Phem language server does not run.")
            return
        }

        // The LSP character counts UTF-16 code units, as the offsets of the IDE.
        val document = editor.document
        val offset = editor.caretModel.offset
        val line = document.getLineNumber(offset)
        val params = TextDocumentPositionParams(client.getDocumentIdentifier(file), Position(line, offset - document.getLineStartOffset(line)))

        ApplicationManager.getApplication().executeOnPooledThread {
            val result = try {
                Result.success(client.sendRequestSync(TIMEOUT_MS) { (it as PhemLanguageServer).compiledFiles(params) })
            } catch (e: Exception) {
                Result.failure(e)
            }

            // The build writes the files outside the IDE: refresh them here, not on the UI thread.
            result.getOrNull()?.let { files -> (listOfNotNull(files.php?.uri) + files.templates.map { it.uri }).forEach { find(it, refresh = true) } }

            ApplicationManager.getApplication().invokeLater({
                if (editor.isDisposed) {
                    return@invokeLater
                }

                result
                    .onSuccess { files -> if (files == null) error(editor, null) else open(project, editor, files) }
                    .onFailure { error(editor, it) }
            }, ModalityState.defaultModalityState(), project.disposed)
        }
    }

    /** Opens the compiled file of the answer, on the UI thread. */
    protected abstract fun open(project: Project, editor: Editor, files: CompiledFiles)

    protected fun navigate(project: Project, editor: Editor, uri: String, line: Int) {
        val file = find(uri, refresh = false)
        if (file == null) {
            HintManager.getInstance().showErrorHint(editor, "Cannot find $uri. Run phemc build.")
            return
        }

        OpenFileDescriptor(project, file, line, 0).navigate(true)
    }

    private fun find(uri: String, refresh: Boolean): VirtualFile? {
        val path = try {
            Path.of(URI(uri))
        } catch (e: Exception) {
            return null
        }

        val fs = LocalFileSystem.getInstance()

        return if (refresh) fs.refreshAndFindFileByNioFile(path) else fs.findFileByNioFile(path)
    }

    /** Shows the message of the server (no build output), or a message for another error. */
    private fun error(editor: Editor, e: Throwable?) {
        val response = generateSequence(e) { it.cause }.filterIsInstance<ResponseErrorException>().firstOrNull()
        val message = response?.responseError?.message ?: "The Phem language server did not answer."
        HintManager.getInstance().showErrorHint(editor, message)
    }

    private companion object {
        const val TIMEOUT_MS = 5000
    }
}

/**
 * Opens the Twig template of the markup at the caret. Outside the markup, a popup shows the
 * templates of the file, with the line of their markup.
 */
class PhemOpenCompiledTemplateAction : PhemOpenCompiledAction() {
    override fun open(project: Project, editor: Editor, files: CompiledFiles) {
        val templates = files.templates
        if (templates.isEmpty()) {
            HintManager.getInstance().showInformationHint(editor, "This file has no markup, so it has no compiled template.")
            return
        }

        val template = templates.firstOrNull { it.current } ?: templates.singleOrNull()
        if (template != null) {
            navigate(project, editor, template.uri, 0)
            return
        }

        JBPopupFactory.getInstance()
            .createPopupChooserBuilder(templates)
            .setTitle("Select the Template of a Markup")
            .setRenderer(TemplateRenderer())
            .setItemChosenCallback { navigate(project, editor, it.uri, 0) }
            .createPopup()
            .showInBestPositionFor(editor)
    }
}

/** A template in the popup: its name and the line of its markup. */
private class TemplateRenderer : SimpleListCellRenderer<CompiledTemplate>() {
    override fun customize(list: JList<out CompiledTemplate>, value: CompiledTemplate?, index: Int, selected: Boolean, hasFocus: Boolean) {
        text = value?.let { "${it.name}  (line ${it.line + 1})" }.orEmpty()
    }
}

/** Opens the compiled PHP file at the line of the caret: it keeps the line numbers of the `.phem` file. */
class PhemOpenCompiledPhpAction : PhemOpenCompiledAction() {
    override fun open(project: Project, editor: Editor, files: CompiledFiles) {
        val php = files.php
        if (php == null) {
            HintManager.getInstance().showErrorHint(editor, "No compiled PHP for this file. Run phemc build.")
            return
        }

        navigate(project, editor, php.uri, php.line)
    }
}
