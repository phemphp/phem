package phem.intellij

import com.intellij.openapi.components.BaseState
import com.intellij.openapi.components.Service
import com.intellij.openapi.components.SimplePersistentStateComponent
import com.intellij.openapi.components.State
import com.intellij.openapi.components.Storage
import com.intellij.openapi.components.service
import com.intellij.openapi.project.Project

/**
 * The settings of the machine: the paths of the executables. The IDE keeps them out of the
 * project, so a project cannot set an executable that the IDE then runs.
 */
@Service(Service.Level.APP)
@State(name = "PhemSettings", storages = [Storage("phem.xml")])
class PhemSettings : SimplePersistentStateComponent<PhemSettings.Options>(Options()) {
    class Options : BaseState() {
        /** The path of a `phemc` binary. Empty: use the bundled server. */
        var phemcPath by string("")

        /** The `node` executable for the bundled server. Empty: `node` from PATH. */
        var nodePath by string("")

        /** Add the closing tag after the user types the `>` of an open tag. */
        var autoClosingTags by property(true)

        /** Change the name of the closing tag with the name of the open tag, and the reverse. */
        var linkedTagEditing by property(true)
    }

    var phemcPath: String
        get() = state.phemcPath.orEmpty().trim()
        set(value) { state.phemcPath = value.trim() }

    var nodePath: String
        get() = state.nodePath.orEmpty().trim()
        set(value) { state.nodePath = value.trim() }

    var autoClosingTags: Boolean
        get() = state.autoClosingTags
        set(value) { state.autoClosingTags = value }

    var linkedTagEditing: Boolean
        get() = state.linkedTagEditing
        set(value) { state.linkedTagEditing = value }

    companion object {
        fun getInstance(): PhemSettings = service()
    }
}

/** The settings of the project. */
@Service(Service.Level.PROJECT)
@State(name = "PhemProjectSettings", storages = [Storage("phem.xml")])
class PhemProjectSettings : SimplePersistentStateComponent<PhemProjectSettings.Options>(Options()) {
    class Options : BaseState() {
        /**
         * The source directory of the `.phem` files, relative to the project root. Empty: the
         * directories of `autoload.psr-4` in `composer.json`.
         */
        var sourceDir by string(DEFAULT_SOURCE_DIR)

        /** The build directory of `phemc build`, relative to the project root. */
        var buildDir by string(DEFAULT_BUILD_DIR)
    }

    var sourceDir: String
        get() = state.sourceDir?.trim() ?: DEFAULT_SOURCE_DIR
        set(value) { state.sourceDir = value.trim() }

    var buildDir: String
        get() = state.buildDir?.trim()?.ifEmpty { null } ?: DEFAULT_BUILD_DIR
        set(value) { state.buildDir = value.trim().ifEmpty { DEFAULT_BUILD_DIR } }

    companion object {
        const val DEFAULT_SOURCE_DIR = ""
        const val DEFAULT_BUILD_DIR = "var/phem"

        fun getInstance(project: Project): PhemProjectSettings = project.service()
    }
}
