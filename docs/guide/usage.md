# Usage

```bash
composer h:ui
```

Aliases: `composer hpbxxtr:upgrade-interactive` · `composer upgrade-interactive`

The command reads the direct dependencies of the current project, resolves the best available patch,
minor and major target for each one, and opens a table.

## Driving the table

1. Move to a package with `↑` / `↓`.
2. Move across the **patch / minor / major** columns with `←` / `→`.
3. Press `space` to select the latest version for the focused bump level.
4. Or press `v` to open the version picker and choose any specific stable release.
5. Press `enter` when you are done, then answer `Upgrade N packages?` (default yes) to apply.

Nothing is written before you answer yes. `Ctrl+C` aborts without touching `composer.json`, and
answering no ends the run with `No packages selected. Nothing to do.`

A list longer than the terminal scrolls with the focus; `↑ N more` / `↓ N more` show what is
hidden above and below.

See [Key bindings](/guide/key-bindings) for the full list, including the vim and Emacs aliases.

## Reading the table

| Marker | Meaning |
|---|---|
| `!` | The version conflicts with the current effective dependency set — the footer explains which chain is broken. See [Conflict detection](/guide/how-it-works#conflict-detection). |
| `⊘` | The version is younger than the configured minimum release age and cannot be selected. See [Minimum release age](/guide/minimum-release-age). |

`require` and `require-dev` are rendered as separate sections. Abandoned packages are flagged with
the replacement Packagist suggests, if any.

The columns follow the rules of `composer outdated --patch-only / --minor-only / --major-only`. For
`0.x` versions the first non-zero segment counts as the major one: `0.11.0` → `0.12.0` is a **major**
upgrade, `0.11.0` → `0.11.1` a **minor** one, and **patch** only covers a fourth segment
(`0.11.0.1`). The version picker uses the same rules.

The footer also carries a `compare` and a `release` link for whatever is focused. Packages hosted on
github.com or gitlab.com get the compare view and the release page; every other package, self-hosted
GitLab included, links to its Packagist page on both lines.

## Applying

On `enter` the plugin writes the new constraints to `composer.json` and then runs one
`composer update` for the selected packages. Every other package keeps its locked version, which
also keeps it out of reach of Composer's cooldown and security-advisory blocking.

When Composer cannot resolve the dependencies that way, the plugin prints
`Composer could not resolve the dependencies with these options.`, explains and shows the next,
wider try, and asks `Run this update?` before it runs it:

1. `composer update <selected>`
2. `composer update <selected> --with-dependencies --minimal-changes`
3. `composer update <selected> --with-all-dependencies --minimal-changes`

`--minimal-changes` (Composer 2.7+) changes only the dependencies that have to change. On older
Composer versions the flag is left out.

If you decline a try or press `Ctrl+C` at the question, the last try fails, or the update fails for
any other reason (a network error, for example), the plugin restores `composer.json` and
`composer.lock` to their state before the upgrade. See [Exit codes](/reference/cli#exit-codes) for
what each case returns.

By default an **exact** version is written:

```bash
composer h:ui
# writes: "vendor/pkg": "1.2.3"
```

Pass `--caret` to write a caret range instead, leaving room for future minor and patch updates:

```bash
composer h:ui --caret
# writes: "vendor/pkg": "^1.2.3"
```

## Non-interactive environments

The command needs a TTY. In CI or when piped it still resolves the packages: with nothing to upgrade
it prints `All direct dependencies are up to date.` and exits with `0`; otherwise it exits with `1`
and `upgrade-interactive requires an interactive terminal.` — see [Exit codes](/reference/cli#exit-codes).

The command reads the installed packages (`vendor/composer/installed.json`), not `composer.lock`.
Run `composer install` first, or it reports nothing to upgrade.
