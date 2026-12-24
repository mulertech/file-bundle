# Release notes for file-bundle

## v2.1.0 - 2026-12-24

WebpConverter makes an image fit to be published: turned upright, brought down to a maximum width, without its metadata (a phone writes where a photo was taken), and encoded as WebP.

- ImageUnreadable is thrown when an image cannot be decoded, naming the file
- The converter needs ext-gd and ext-exif, which the bundle only suggests: a project converting images declares them itself

## v2.0.0 - 2026-11-19

BREAKING CHANGES:

- The file manager no longer journals upload failures at error level before throwing: the caller reports them. A caller catching `FileException` without logging must now log it, or its storage faults go unreported.

New features:

- `FileRejected` (extends `FileException`) is thrown when a file is too large or of a type not allowed, with its `reason`, `filename`, `maxSize` and `mimeType`, so a caller can tell a rejection the sender can fix from a server fault.
- A file stopped by PHP's `upload_max_filesize` is rejected as too large, instead of failing the type check.
- A file not received for a server reason fails with PHP's own explanation.

Fixes:

- A storage failure names the file and the path in its message and keeps the original exception as its previous one.

## v1.2.1 - 2026-11-19

Fixes:

- FileManager::delete() removes the database row before the file on disk. A row still referenced by a foreign key made the flush throw after the file was already unlinked, leaving a row without content; the content now stays on disk whenever the database refuses the deletion.
- The deletion log entries carry the id of the deleted file, which Doctrine clears on removal.

## v1.2.0 - 2026-11-09

A bundle can choose where its files are stored, the same way on every site.

### Added

- `StorageTargetInterface`: an upload context that implements it sets the directory (for example `blog/images`) and the start of the stored file name (for example `image-12-`). The site's directory strategy is not used for that upload. The unique part and the extension are added after the prefix.
- A target whose directory or prefix would write outside the storage directory is refused with an `InvalidArgumentException` naming the target. This covers `..`, an absolute path and a `/` in the prefix.

### Unchanged

- Any other upload context still goes through the site's directory strategy.
- Files already stored keep their path: each file's path is saved on the file itself.

## v1.1.0 - 2026-06-04

### v1.1.0

Adds Symfony 8 support and hardens file operations.

#### Added

- Symfony 8.0 / 8.1 compatibility across all required components (config, dependency-injection, http-foundation, http-kernel, mime, string).
  The bundle still supports Symfony 6.4 and 7.0.

#### Changed

- Improved error handling for file operations: failed `unlink` and write
  operations are now logged with clearer checks.
- CI: upgraded GitHub Actions (`actions/checkout` v6, `ramsey/composer-install` v4,
  `nick-fields/retry` v4) and PHP test matrix on 8.4 / 8.5.

#### Security

- Updated `twig/twig` to 3.27.1 (dev dependency) to address the May 2026
  Twig sandbox advisories (CVE-2026-46639 and related).

**Compatibility:** PHP 8.4+ · Symfony 6.4 / 7.0 / 8.0 · Doctrine ORM 2.19+ / 3.0+

## v1.0.0 - 2026-04-04

Symfony bundle for file upload management with metadata tracking, configurable validation, and an extensible entity.

Features

- AbstractFile MappedSuperclass — extensible base entity with filename, stored filename, filepath, MIME type, size, extension, and public flag
- FileManagerInterface — upload, delete, path resolution, disk existence check, file size formatting
- Configurable validation — MIME type whitelist (15 types by default) and max file size (50 MB by default)
- DirectoryStrategyInterface — pluggable directory naming strategy (ships with DefaultDirectoryStrategy: uploader_{id}/)
- Twig functions — file_exists_on_disk() and format_file_size() (auto-registered when Twig is available)
- Full configuration tree via mulertech_file extension alias
