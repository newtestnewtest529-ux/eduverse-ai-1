# Workspace logo upload

Owners and workspace admins can upload a logo in Settings → Institution profile. The HTTPS logo URL remains an alternative. The uploaded logo takes priority; “Remove upload / use saved URL” deletes the upload and restores the stored URL, or no logo if the URL is blank. Clearing the URL is done through Save institution profile. Image upload is an explicit separate save so users can tell previewed and saved images apart.

## Processing and presentation

- Accept PNG, JPEG and WebP; reject SVG, GIF and other types. Input limit: 4 MB, 4096 pixels per side and 8 million pixels.
- Verify extension, server-detected MIME, image dimensions and successful decoding. Do not trust the browser's MIME declaration.
- Correct JPEG EXIF orientation before resizing. Fit proportionally within 512 × 256 pixels without cropping or upscaling. Preserve PNG transparency and re-encode the decoded pixels as PNG; metadata and original filenames are not retained.
- Limit processed PNG to 256 KB. One current logo is stored in the workspace's tenant_settings JSON record. Replacement overwrites that record; deletion removes it. Database backups therefore include it, and rebuilding the app container does not erase it. This bounded thumbnail storage is not a general media library or CDN/object-storage implementation.
- The header uses object-fit: contain, with a maximum 120 × 40 display box (64 × 32 on narrow screens). A failed external logo load leaves the institution name visible. Preview uses a larger contained box.
- Selection displays a local preview and a not-yet-saved message. Server success updates preview/header with canonical processed bytes and shows a toast. Failed uploads do not replace the saved logo.

## API and authorization

`POST /api/v1/workspace/logo` accepts multipart/form-data field `logo`; `DELETE /api/v1/workspace/logo` removes it. Both require owner/workspace-admin permissions and the authenticated tenant. Writes are transactional, lock the tenant row and record an audit event without copying image contents into the audit log. `/workspace/profile` additionally returns effective `logo` metadata; `/auth/me.workspace_logo_url` returns its effective image source for signed-in members. Existing profile fields remain unchanged by an upload.

Only re-encoded PNG data URLs are accepted by the header's local-image path. External URL fields still require HTTPS. No arbitrary files, scripts or SVG markup are served from a public upload directory. Different workspaces retain separate logo records. Concurrent uploads are serialized with last successful write winning; historical versions and conflict warnings are not provided.

## Boundaries

Upload attempts are limited to 20 per workspace per minute, including rejected files. Requests above that limit return HTTP 429. The upload test verifies this limit. It also checks JPEG EXIF rotation, no upscaling of small images, and removal of appended metadata by re-encoding. Logo previews suppress referrer headers for external URL alternatives.

This implements workspace logos, not arbitrary document fields for a future form builder. Animation, HEIC/AVIF, a crop editor, original-image download, upload history, public landing-page branding and multi-resolution object storage are not included. External URL alternatives depend on the external host and are not downloaded or resized by the server. Logo processing does not imply a general malware-scanning service; image libraries must remain patched.

The validation/re-encoding approach follows [OWASP upload guidance](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html). [PHP GD alpha preservation](https://www.php.net/manual/en/function.imagesavealpha.php) is explicitly enabled for normalized PNGs.

`tests/workspace-logo.test.mjs` covers normalization of PNG/JPEG/WebP, transparency, invalid/oversized inputs, role denial, workspace isolation, learner-visible branding, profile preservation, mobile upload, reload persistence, contained header rendering and URL fallback/removal. Run against the image built with GD/EXIF support.
