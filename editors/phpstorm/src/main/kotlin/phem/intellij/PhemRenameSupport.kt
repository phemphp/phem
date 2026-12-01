package phem.intellij

import com.intellij.openapi.application.ApplicationManager
import com.intellij.openapi.fileEditor.FileDocumentManager
import com.intellij.platform.lsp.api.customization.LspRenameSupport
import com.intellij.psi.PsiFile

/**
 * A rename also changes the `.php` files of the project. The server gets only the `.phem`
 * documents and reads the `.php` files on disk, so the plugin saves the unsaved `.php` documents
 * before the rename: the ranges of the edits then match the text in the editor.
 */
class PhemRenameSupport : LspRenameSupport() {
    override fun shouldRunRename(file: PsiFile): Boolean {
        val application = ApplicationManager.getApplication()
        if (application.isDispatchThread) {
            val documents = FileDocumentManager.getInstance()
            documents.unsavedDocuments
                .filter { documents.getFile(it)?.extension == "php" }
                .forEach { documents.saveDocument(it) }
        }

        return super.shouldRunRename(file)
    }
}
