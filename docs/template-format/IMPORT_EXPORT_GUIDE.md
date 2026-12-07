# Import and Export Guide

## Importing a template

**Story Studio → Import Templates** has three tabs:

| Tab | Accepts |
| --- | --- |
| **Upload package** | `.zip` (see [ATP_SPECIFICATION.md §1.2](ATP_SPECIFICATION.md#12-zip-archive)) or a single `.atp.json` / `.json` file, up to 20 MB |
| **Paste JSON** | A full package or a bare template object. Markdown code fences are removed automatically. |
| **Generate with AI** | Builds a prompt for any AI assistant; see [AI_TEMPLATE_GENERATION_PROMPT.md](AI_TEMPLATE_GENERATION_PROMPT.md). |

### What happens on import

1. **Inspect.** The package is uploaded to a protected staging folder (`wp-content/uploads/advercio-story-studio/staging/`, which denies web access), read, and validated. **Nothing is installed yet.**
2. **Report.** You see the PASS / WARNING / ERROR list with JSON paths, plus:
   - template name, id, version, category and author;
   - the content fields it defines;
   - the bundled images;
   - a live preview at desktop, tablet and mobile width, rendered in a sandboxed frame with no scripts.
3. **Conflict check.** If a template with the same `id` is installed, you see the installed and incoming versions, how many stories use it, and a summary of the differences (elements added/removed/modified, fields added/removed/retyped, colour/font and page-setting changes). Then choose:
   - **Install as a separate copy (safest).** The template gets a new id (`…-copy`); nothing existing changes.
   - **Update the installed template.** This adds a new version to the existing template. Stories built on it keep their current design until an editor migrates them in the Composer.
4. **Confirm.** Tick *"I have reviewed the validation report and preview…"* and click **Install template**. The server re-checks permissions and the staging token (valid for one hour), installs the template, and copies bundled images into the Media Library.
5. **Next steps.** Open it in Template Studio or create a story with it straight away.

A package with any ERROR cannot be installed. Nothing on the site changes, and the staged file is removed when it expires.

### Who can import

Users with the **Import templates** capability: Administrators, Managing Editors and Designers.

## Exporting a template

In **Template Library**, open a template's menu and choose:

| Export | Contents | Use when |
| --- | --- | --- |
| **Download ZIP package** | `manifest.json`, `template.json`, `documentation.txt`, and every bundled image under `assets/` | Moving a template to another site, backups, sharing with designers |
| **Download JSON package** | One `.atp.json` file. Bundled images are referenced by their absolute URL on this site. | Quick review, version control, giving a template to an AI assistant to revise |

The ZIP export is the complete, portable form. If the server lacks PHP's `ZipArchive`, the JSON export is offered instead.

> Images referenced by URL in a JSON export must remain publicly reachable for the template to show them on another site. ZIP exports carry their own copies.

Exports always use the template's **current** version. To export an older version, restore it first (Library → Versions → Restore version), which creates a new current version from that snapshot.

## Moving templates between sites

1. On the source site, export a **ZIP package**.
2. On the target site, import it. If the template already exists there, choose **Update the installed template** to keep one lineage, or **Install as a separate copy** to compare side by side.
3. Stories are not exported with templates: they are WordPress posts and move with the normal WordPress export or migration tools. A story keeps its own snapshot of the template, so it renders correctly even if the template is missing on the target site.

## Version control workflow (for design teams)

```bash
# Export JSON from the Library, then:
node bin/validate-templates.mjs path/to/my-template.atp.json   # schema check with readable errors
git add my-template.atp.json && git commit -m "Template: tighten mobile hero"
```

Re-import with **Update the installed template** to publish the change as a new version on the site.

## Troubleshooting

| Message | Meaning / fix |
| --- | --- |
| `The ZIP must contain template.json at its root.` | Zip the *contents* of the folder, not the folder itself. |
| `Unsafe file path in archive` | The ZIP contains absolute paths or `..`. Re-create it with a standard tool. |
| `… has a suspicious compression ratio` | The file expands more than 100×. Usually a malformed archive. |
| `Unsupported element type "…"` | Use only [supported components](SUPPORTED_COMPONENTS.md). |
| `This template requires Advercio Story Studio X or newer` | Update the plugin, or lower `minPluginVersion` if the template doesn't need newer features. |
| `manifest.templateId … does not match template.id` | Make them equal, or remove `templateId` from the manifest. |
| `File "…" is not declared in template.assets` | Add an `assets` entry for the image, or remove the file. |
| `The inspected package has expired. Please upload it again.` | Staged packages live for one hour. Upload the package again. |
