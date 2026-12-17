package phem.intellij

import com.intellij.openapi.fileChooser.FileChooserDescriptorFactory
import com.intellij.openapi.options.BoundConfigurable
import com.intellij.openapi.project.Project
import com.intellij.openapi.ui.DialogPanel
import com.intellij.ui.dsl.builder.AlignX
import com.intellij.ui.dsl.builder.bindSelected
import com.intellij.ui.dsl.builder.bindText
import com.intellij.ui.dsl.builder.panel

/** Settings | Languages & Frameworks | Phem. */
class PhemConfigurable(private val project: Project) : BoundConfigurable("Phem") {
    private val settings = PhemSettings.getInstance()
    private val projectSettings = PhemProjectSettings.getInstance(project)

    override fun createPanel(): DialogPanel = panel {
        group("Language Server") {
            row("phemc path:") {
                textFieldWithBrowseButton(
                    FileChooserDescriptorFactory.createSingleFileNoJarsDescriptor().withTitle("Select phemc"),
                    project,
                )
                    .bindText(settings::phemcPath)
                    .align(AlignX.FILL)
                    .comment("Optional. When it is set, the plugin runs <code>phemc lsp</code>. Empty: the plugin runs the bundled server with Node.js.")
            }
            row("Node.js path:") {
                textFieldWithBrowseButton(
                    FileChooserDescriptorFactory.createSingleFileNoJarsDescriptor().withTitle("Select Node.js"),
                    project,
                )
                    .bindText(settings::nodePath)
                    .align(AlignX.FILL)
                    .comment("The <code>node</code> executable for the bundled server. Empty: <code>node</code> from PATH.")
            }
        }
        group("Editor") {
            row {
                checkBox("Add the closing tag")
                    .bindSelected(settings::autoClosingTags)
                    .comment("When you type the <code>&gt;</code> of an open tag, add its closing tag: <code>&lt;div&gt;</code> becomes <code>&lt;div&gt;&lt;/div&gt;</code>.")
            }
            row {
                checkBox("Change the closing tag with the open tag")
                    .bindSelected(settings::linkedTagEditing)
                    .comment("When you change the name of an open tag, change the name of its closing tag, and the reverse: <code>&lt;div&gt;&lt;/div&gt;</code> becomes <code>&lt;section&gt;&lt;/section&gt;</code>.")
            }
        }
        group("Project") {
            row("Source directory:") {
                textField()
                    .bindText(projectSettings::sourceDir)
                    .align(AlignX.FILL)
                    .comment("The directory of the <code>.phem</code> files, relative to the project root (the nearest directory with <code>composer.json</code>). Leave it empty to use the directories of <code>autoload.psr-4</code> in <code>composer.json</code>, each checked on its own.")
            }
            row("Build directory:") {
                textField()
                    .bindText(projectSettings::buildDir)
                    .align(AlignX.FILL)
                    .comment("The build directory of <code>phemc build</code> (its <code>--out</code> option), relative to the project root. <b>Open Compiled Template</b> and <b>Open Compiled PHP</b> open its files.")
            }
        }
    }

    override fun apply() {
        val server = serverSettings()
        super.apply()

        // Only the settings of the server need a restart.
        if (server != serverSettings()) {
            PhemLspIntegrationProvider.restartAll()
        }
    }

    private fun serverSettings(): List<String> =
        listOf(settings.phemcPath, settings.nodePath, projectSettings.sourceDir, projectSettings.buildDir)
}
