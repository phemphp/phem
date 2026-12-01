package phem.intellij

import com.intellij.openapi.Disposable
import com.intellij.openapi.application.ApplicationManager
import com.intellij.openapi.application.ModalityState
import com.intellij.openapi.command.CommandEvent
import com.intellij.openapi.command.CommandListener
import com.intellij.openapi.command.undo.UndoManager
import com.intellij.openapi.editor.Document
import com.intellij.openapi.editor.Editor
import com.intellij.openapi.editor.EditorKind
import com.intellij.openapi.editor.event.CaretEvent
import com.intellij.openapi.editor.event.CaretListener
import com.intellij.openapi.editor.event.DocumentEvent
import com.intellij.openapi.editor.event.DocumentListener
import com.intellij.openapi.editor.event.EditorFactoryEvent
import com.intellij.openapi.editor.event.EditorFactoryListener
import com.intellij.openapi.fileEditor.FileDocumentManager
import com.intellij.openapi.project.Project
import com.intellij.openapi.util.Disposer
import com.intellij.openapi.util.Key
import com.intellij.openapi.vfs.VirtualFile
import com.intellij.platform.lsp.api.LspClientManager
import org.eclipse.lsp4j.LinkedEditingRangeParams
import org.eclipse.lsp4j.LinkedEditingRanges
import org.eclipse.lsp4j.Position

/**
 * Links the name of an open tag and the name of its closing tag: a change of one name also
 * changes the other (`<div>...</div>` becomes `<section>...</section>`). The LSP API of the IDE
 * has no linked editing, so the plugin sends the `textDocument/linkedEditingRange` request of the
 * server itself.
 */
class PhemLinkedTagEditing : EditorFactoryListener {
    override fun editorCreated(event: EditorFactoryEvent) {
        val editor = event.editor
        val project = editor.project ?: return
        val file = FileDocumentManager.getInstance().getFile(editor.document) ?: return
        if (editor.editorKind != EditorKind.MAIN_EDITOR || editor.isViewer || !PhemPlugin.isPhemFile(file)) {
            return
        }

        val session = LinkedTagSession(editor, project, file)
        editor.putUserData(SESSION, session)
    }

    override fun editorReleased(event: EditorFactoryEvent) {
        event.editor.getUserData(SESSION)?.let { Disposer.dispose(it) }
        event.editor.putUserData(SESSION, null)
    }

    private companion object {
        val SESSION = Key.create<LinkedTagSession>("phem.linkedTagSession")
    }
}

/** The range of a tag name. The session moves it when the document changes. */
private class Name(var start: Int, var end: Int) {
    fun contains(offset: Int): Boolean = offset in start..end
}

/**
 * The linked names of one editor. When the caret enters the name of a tag, the session asks the
 * server for the two names. A change in one name changes the other name at the end of the same
 * command, so one undo reverts the two names.
 */
private class LinkedTagSession(
    private val editor: Editor,
    private val project: Project,
    private val file: VirtualFile,
) : Disposable {
    private val document: Document = editor.document

    /** The open name and the closing name. */
    private var names: Pair<Name, Name>? = null
    private var pattern: Regex? = null

    /** The name that the current command changed. */
    private var edited: Name? = null

    /** True after dispose(): an answer of the server that comes later does nothing. */
    @Volatile
    private var disposed = false

    /** The current command changed the two names: for example a rename or a quick fix. */
    private var conflict = false

    /** The session changes the other name. */
    private var syncing = false

    /** Increases with each request: only the answer of the last request counts. */
    private var generation = 0

    /** The stamp of the last change that moved the names. */
    private var moved = -1L

    init {
        editor.caretModel.addCaretListener(object : CaretListener {
            override fun caretPositionChanged(event: CaretEvent) = caretMoved()
        }, this)
        document.addDocumentListener(object : DocumentListener {
            override fun documentChanged(event: DocumentEvent) = changed(event)
        }, this)
        ApplicationManager.getApplication().messageBus.connect(this)
            .subscribe(CommandListener.TOPIC, object : CommandListener {
                override fun beforeCommandFinished(event: CommandEvent) = sync()
            })
    }

    private fun caretMoved() {
        if (editor.caretModel.caretCount != 1) {
            clear()
            return
        }

        // The caret moved with a change that the names do not have yet, for example a typed
        // character. The next change of the caret checks it.
        val current = names
        if (current != null && document.modificationStamp != moved) {
            return
        }

        val offset = editor.caretModel.offset
        if (current != null && (current.first.contains(offset) || current.second.contains(offset))) {
            return
        }

        clear()

        if (PhemSettings.getInstance().linkedTagEditing && inTagName(offset)) {
            request(offset)
        }
    }

    /** Sends the request on a background thread, and keeps the names when nothing changed in the meantime. */
    private fun request(offset: Int) {
        val client = LspClientManager.getInstance(project)
            .getClients(PhemLspIntegrationProvider::class.java)
            .firstOrNull()
            ?: return

        // The LSP character counts UTF-16 code units, as the offsets of the IDE.
        val stamp = document.modificationStamp
        val request = ++generation
        val line = document.getLineNumber(offset)
        val params = LinkedEditingRangeParams(
            client.getDocumentIdentifier(file),
            Position(line, offset - document.getLineStartOffset(line)),
        )

        ApplicationManager.getApplication().executeOnPooledThread {
            val ranges = try {
                client.sendRequestSync(TIMEOUT_MS) { it.textDocumentService.linkedEditingRange(params) }
            } catch (e: Exception) {
                null
            }

            if (ranges == null || ranges.ranges.size != 2) {
                return@executeOnPooledThread
            }

            ApplicationManager.getApplication().invokeLater({
                val unchanged = request == generation &&
                    document.modificationStamp == stamp &&
                    editor.caretModel.caretCount == 1 &&
                    editor.caretModel.offset == offset
                if (unchanged) {
                    link(ranges)
                }
            }, ModalityState.defaultModalityState(), { disposed })
        }
    }

    /**
     * Keeps the names of the answer. The server can answer for an older text, so the names must
     * be the same name, after `<` and `</`.
     */
    private fun link(ranges: LinkedEditingRanges) {
        val (open, close) = ranges.ranges.map { Name(offsetOf(it.start), offsetOf(it.end)) }
        val pattern = ranges.wordPattern?.let { runCatching { Regex(it) }.getOrNull() }
        val text = document.charsSequence

        val valid = open.start in 1 until open.end &&
            open.end <= close.start - 2 &&
            close.end <= text.length &&
            text[open.start - 1] == '<' &&
            text.substring(close.start - 2, close.start) == "</" &&
            text.substring(close.start, close.end) == text.substring(open.start, open.end) &&
            (pattern == null || pattern.matches(text.substring(open.start, open.end)))
        if (!valid) {
            return
        }

        this.names = open to close
        this.pattern = pattern
        this.moved = document.modificationStamp
    }

    /**
     * Moves the names after a change. A change in a name, also at its start or at its end, makes
     * it the edited name. A change across a name ends the link.
     */
    private fun changed(event: DocumentEvent) {
        moved = document.modificationStamp
        val current = names ?: return

        if (UndoManager.getInstance(project).isUndoOrRedoInProgress) {
            clear()
            return
        }

        val start = event.offset
        val end = event.offset + event.oldLength
        val delta = event.newLength - event.oldLength
        var inside: Name? = null

        for (name in listOf(current.first, current.second)) {
            when {
                name.start <= start && end <= name.end -> {
                    name.end += delta
                    inside = name
                }
                end <= name.start -> {
                    name.start += delta
                    name.end += delta
                }
                start >= name.end -> {}
                else -> {
                    clear()
                    return
                }
            }
        }

        if (syncing || inside == null) {
            return
        }

        if (edited == null || edited === inside) {
            edited = inside
        } else {
            conflict = true
        }
    }

    /** Changes the other name at the end of the command that changed one name. */
    private fun sync() {
        val current = names
        val source = edited
        val skip = conflict
        edited = null
        conflict = false

        if (current == null || source == null) {
            return
        }

        if (skip || !PhemSettings.getInstance().linkedTagEditing) {
            clear()
            return
        }

        val target = if (source === current.first) current.second else current.first
        val text = document.charsSequence
        val name = text.substring(source.start, source.end)

        // A name that is not a tag name (`<div class`) ends the link.
        if (name.isNotEmpty() && pattern?.matches(name) == false) {
            clear()
            return
        }

        if (text.substring(target.start, target.end) == name) {
            return
        }

        syncing = true

        try {
            ApplicationManager.getApplication().runWriteAction {
                document.replaceString(target.start, target.end, name)
            }
        } finally {
            syncing = false
        }
    }

    /** A cheap check before a request: the caret is in a name that follows `<` or `</`. */
    private fun inTagName(offset: Int): Boolean {
        val text = document.charsSequence
        var start = offset
        while (start > 0 && isNameChar(text[start - 1])) {
            start--
        }

        val before = text.getOrNull(start - 1)

        return before == '<' || (before == '/' && text.getOrNull(start - 2) == '<')
    }

    private fun isNameChar(c: Char): Boolean = c.isLetterOrDigit() || c in "_.:\\-"

    private fun offsetOf(position: Position): Int {
        val line = position.line.coerceIn(0, maxOf(document.lineCount - 1, 0))

        return (document.getLineStartOffset(line) + position.character).coerceIn(0, document.getLineEndOffset(line))
    }

    private fun clear() {
        names = null
        pattern = null
        edited = null
        conflict = false
        generation++
    }

    override fun dispose() {
        disposed = true
        clear()
    }

    private companion object {
        const val TIMEOUT_MS = 2000
    }
}
