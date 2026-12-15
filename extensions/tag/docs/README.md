# Tag extension

The `tag` extension prepares and publishes stable releases for any Git
project. Install it with Arranger, then run it from the Git repository you want
to release.

Install the extension with `./arranger extensions add tag`, then run
`./arranger tag:publish` from the target Git repository. The command must run
in an interactive terminal.

The command fetches release tags, checks that the working tree is clean, and
asks for a patch, minor, or major version bump. For the first release, it
suggests a version already referenced in tracked Markdown, or `v0.1.0` when
none is found. It offers to update tracked Markdown references and create a
documentation commit, then asks for a final confirmation before publishing.

The default Git remote is `origin`. Set `TAG_REMOTE` to use another
configured remote. The command pushes the documentation branch first when a
documentation commit is requested, then creates and pushes an annotated tag.
If publishing fails after a local commit or tag is created, the error message
describes the local state and the retry command where applicable.
