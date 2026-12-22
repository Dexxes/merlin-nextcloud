# Stubs for deprecated transitive dependencies

`package.json` overrides two packages that npm reports as deprecated on every
install and that only reach Merlin through `@nextcloud/dialogs`. Neither ends
up in the built bundle.

- `axios-retry` (used by `@nextcloud/files` for chunked uploads) does not
  retry. Merlin does not use that code. If a future change does, the browser
  console says so; add a real retry then.
- `node-domexception` (used by `fetch-blob`, Node.js only) is the built-in
  `DOMException`.

Remove a stub and its override once the upstream package drops the dependency.
