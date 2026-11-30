package phem.intellij.debug

import java.nio.file.Files
import java.nio.file.Path

/**
 * The map of the compiled PHP files to their `.phem` files: `.xdebug/phem.map` in the project
 * root. `phemc build` writes it for Xdebug. A line is `<compiled PHP> = <.phem file>`. A relative
 * path starts with `./` and is relative to the project root.
 */
class PhemXdebugMap private constructor(private val phemOf: Map<Path, Path>) {
    private val phpOf: Map<Path, Path> = phemOf.entries.associate { (php, phem) -> phem to php }

    /** The compiled PHP file of a `.phem` file, or null. */
    fun php(phem: Path): Path? = phpOf[phem.normalize()]

    /** The `.phem` file of a compiled PHP file, or null. */
    fun phem(php: Path): Path? = phemOf[php.normalize()]

    companion object {
        const val FILE = ".xdebug/phem.map"

        /** The map of the project of a file: the nearest parent directory with the map. */
        fun of(file: Path): PhemXdebugMap? {
            var dir = file.parent
            while (dir != null) {
                val map = dir.resolve(FILE)
                if (Files.isRegularFile(map)) {
                    return parse(Files.readString(map), dir)
                }

                dir = dir.parent
            }

            return null
        }

        /** Reads the lines of a map. `root` is the directory of the relative paths. */
        fun parse(text: String, root: Path): PhemXdebugMap {
            val phemOf = mutableMapOf<Path, Path>()
            for (line in text.lineSequence()) {
                val sides = line.trim().takeUnless { it.isEmpty() || it.startsWith("#") }?.split(" = ")
                if (sides?.size != 2) {
                    continue
                }

                phemOf[root.resolve(sides[0].trim()).normalize()] = root.resolve(sides[1].trim()).normalize()
            }

            return PhemXdebugMap(phemOf)
        }
    }
}
