# JoomGallery Article Package

One Joomla package (`pkg_joomgalleryarticle`) for using [JoomGallery](https://www.joomgalleryfriends.net/) 4 images in articles. It contains three plugins that also exist on their own:

| Plugin | Repository |
| --- | --- |
| JoomBu editor button (`editors-xtd/joombu`) | [Tazzios/JoomBu](https://github.com/Tazzios/JoomBu) |
| JoomGallery content plugin (`content/joomgallery`) | [Tazzios/JoomGalleryPlugin](https://github.com/Tazzios/JoomGalleryPlugin) |
| JoomGallery media form field (`system/joommediaformfield`) | [Tazzios/JoomMediaFormField](https://github.com/Tazzios/JoomMediaFormField) |

Requires JoomGallery 4, Joomla 5 or 6 and PHP 8.1 or newer. The package enables the three plugins when it is installed. The separate plugins keep their own update servers and can still be installed on their own.

## Build

This repository holds only the package manifest, the installer script and the build tooling. The plugins come from their own repositories (see `sources.json`): the newest release of each.

```
node tools/release.js build                 # newest release of each plugin
node tools/release.js build --from <dir>    # newest matching zips in <dir>, for testing
```

The result is `dist/pkg_joomgalleryarticle-<version>.zip`. Needs Node.js 18 or newer.

## Release

1. Add the changes under `Unreleased` in `changelog.md`.
2. Run the workflow **Release** with a version, for example `1.0.0`: it sets the version, builds the package from the newest plugin releases and creates the GitHub release.
3. Test the zip, then run **Offer update to existing installs**. It opens a pull request that adds the version to `updates.xml` and `changelog.xml`. Merging it offers the update to installed sites.
