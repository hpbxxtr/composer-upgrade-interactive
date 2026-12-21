#-- h:ui
#--- docs
DOCS_DIR ?= ${PWD}/docs
# Bun runs in the `bun` compose service, never on the host. Its version comes from
# `packageManager` in docs/package.json, which CI's setup-bun reads too.
BUN_VERSION ?= $(shell sed -n 's/^ *"packageManager": *"bun@\([^"]*\)".*/\1/p' ${DOCS_DIR}/package.json)
DOCS_RUN ?= BUN_VERSION=${BUN_VERSION} docker compose run --rm
DOCS_BUN ?= ${DOCS_RUN} bun bun
DOCS_SERVE ?= ${DOCS_RUN} --service-ports bun bun

#-- h:ui
#--- docs
docs-install: #~~ installs the documentation site dependencies (bun install, in a container)
	${DOCS_BUN} install --frozen-lockfile

docs-node-modules: #~~ installs the documentation dependencies when they are missing #v
	@[ -d "${DOCS_DIR}/node_modules" ] || make -s docs-install

docs-dev: docs-node-modules #~~ serves the documentation site on http://localhost:5173 with live reload
	${DOCS_SERVE} --bun run docs:dev --host 0.0.0.0 --port 5173

docs-build: docs-node-modules #~~ builds the static documentation site (fails on dead links)
	${DOCS_BUN} --bun run docs:build

docs-preview: docs-build #~~ serves the built documentation site on http://localhost:4173
	${DOCS_SERVE} --bun run docs:preview --host 0.0.0.0 --port 4173

docs-update: #~~ updates the documentation site dependencies and the bun lock file
	${DOCS_BUN} update

docs-clean: #~~ removes the documentation build output and cache
	rm -rf ${DOCS_DIR}/.vitepress/dist ${DOCS_DIR}/.vitepress/cache

docs: docs-build #~~ builds the documentation site
