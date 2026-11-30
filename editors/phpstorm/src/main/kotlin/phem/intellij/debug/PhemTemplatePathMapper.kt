package phem.intellij.debug

import com.intellij.openapi.fileTypes.FileType
import com.intellij.openapi.project.Project
import com.intellij.openapi.vfs.LocalFileSystem
import com.intellij.openapi.vfs.VirtualFile
import com.intellij.xdebugger.XDebuggerUtil
import com.intellij.xdebugger.XSourcePosition
import com.jetbrains.php.debug.template.PhpTemplateDebugStateService
import com.jetbrains.php.debug.template.PhpTemplateLanguagePathMapper
import com.jetbrains.php.util.pathmapper.PhpPathMapper
import org.jetbrains.plugins.textmate.TextMateFileType
import phem.intellij.PhemPlugin
import java.nio.file.Path

/**
 * Breakpoints in `.phem` files. The PHP debugger accepts a breakpoint in a template file, and
 * sets it in the compiled PHP. The compiled PHP of a `.phem` file keeps its line numbers, so the
 * line stays the same. `.xdebug/phem.map` gives the files.
 */
class PhemTemplatePathMapper : PhpTemplateLanguagePathMapper() {
    // The TextMate bundle gives the `.phem` files the TextMate file type. A breakpoint in another
    // TextMate file has no compiled PHP: mapToPhp() returns null for it.
    override fun isTemplateFileType(fileType: FileType): Boolean = fileType is TextMateFileType

    override fun isGeneratedFile(file: VirtualFile, project: Project): Boolean =
        file.extension == "php" && phemOf(file) != null

    override fun mapToPhp(position: XSourcePosition, project: Project, pathMapper: PhpPathMapper): XSourcePosition? {
        val file = position.file
        if (!PhemPlugin.isPhemFile(file) || !file.isInLocalFileSystem) {
            return null
        }

        val php = PhemXdebugMap.of(file.toNioPath())?.php(file.toNioPath()) ?: return null

        return moved(position, LocalFileSystem.getInstance().refreshAndFindFileByNioFile(php))
    }

    override fun mapToTemplate(position: XSourcePosition?, project: Project, pathMapper: PhpPathMapper): XSourcePosition? {
        val phem = position?.let { phemOf(it.file) } ?: return null

        return moved(position, LocalFileSystem.getInstance().findFileByNioFile(phem))
    }

    // The settings of the template debugging (the cache path) are for Twig and Blade. The map
    // gives the files of phem, so there are no settings: null gives no cache path.
    override fun getTemplateDebugInstance(project: Project): PhpTemplateDebugStateService? = null

    /** The `.phem` file of a compiled PHP file, or null. */
    private fun phemOf(file: VirtualFile): Path? {
        if (!file.isInLocalFileSystem) {
            return null
        }

        return PhemXdebugMap.of(file.toNioPath())?.phem(file.toNioPath())
    }

    /** The same line in another file. */
    private fun moved(position: XSourcePosition, file: VirtualFile?): XSourcePosition? =
        file?.let { XDebuggerUtil.getInstance().createPosition(it, position.line) }
}
