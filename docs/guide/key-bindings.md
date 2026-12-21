# Key bindings

## Normal mode

| Key | Action |
|---|---|
| `↑` / `k` / `Ctrl+P` | Move up |
| `↓` / `j` / `Ctrl+N` | Move down |
| `←` / `h` / `Ctrl+B` | Move left (previous bump column) |
| `→` / `l` / `Ctrl+F` | Move right (next bump column) |
| `space` | Toggle selection (latest version for the focused bump) |
| `v` | Open the version picker for the focused cell |
| `a` | Edit the [minimum release age](/guide/minimum-release-age) |
| `enter` | Finish selecting; asks `Upgrade N packages?` before anything is written |
| `Ctrl+C` | Abort the run (exit code `1`, nothing written) |

`←` / `→` only visit the bump columns the package has and wrap around at either end. Moving to
another row puts the focus back on its first column.

## Version picker

| Key | Action |
|---|---|
| `↑` / `↓` / `k` / `j` / `Ctrl+P` / `Ctrl+N` | Navigate versions within the current column |
| `←` / `→` / `h` / `l` / `Ctrl+B` / `Ctrl+F` | Switch between version columns (oldest left, newest right; the cursor starts on the newest) |
| `space` | Select the highlighted version and close the picker |
| `a` | Edit the minimum release age |
| `esc` / `←` / `h` at the first column | Close the picker without changing the selection |
| `enter` | Finish selecting, as in normal mode |
| `Ctrl+C` | Abort the run |

## Age input

| Key | Action |
|---|---|
| `enter` | Apply the typed threshold (empty value turns the gate off) |
| `esc` | Discard and keep the previous threshold |
| `backspace` / `Ctrl+H` | Delete the character before the cursor |
| `Ctrl+U` | Clear the field |
| `Ctrl+C` | Abort the run |

The field takes up to 10 characters.
