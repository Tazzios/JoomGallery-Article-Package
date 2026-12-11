# JoomGallery Article Package

One Joomla package (`pkg_joomgalleryarticle`) for using [JoomGallery](https://www.joomgalleryfriends.net/) 4 images in articles. It contains three plugins that also exist on their own:

| Plugin | Folder |
| --- | --- |
| JoomGallery editor button (`editors-xtd/joomgallery`) | `src/plg_editors-xtd_joomgallery` |
| JoomGallery content plugin (`content/joomgallery`) | `src/plg_content_joomgallery` |
| JoomGallery media form field (`system/joommediaformfield`) | `src/plg_system_joommediaformfield` |

The source of the three plugins lives in this repository. They were developed in the repositories JoomBu, JoomGalleryPlugin and JoomMediaFormField. All have the version number of the package and no update server of their own: updates come through the package. Installing the package over separately installed plugins updates them.

Requires JoomGallery 4, Joomla 5 or 6 and PHP 8.1 or newer. The package enables the three plugins when it is installed.

## Build

```
node tools/release.js build
```

The result is `dist/pkg_joomgalleryarticle-<version>.zip`. Needs Node.js 18 or newer, no packages.

## Release

1. Add the changes under `Unreleased` in `changelog.md`.
2. Run the workflow **Release** with a version, for example `1.0.0`: it sets the version, builds the package from `src/` and creates the GitHub release.
3. Test the zip, then run **Offer update to existing installs**. It opens a pull request that adds the version to `updates.xml` and `changelog.xml`. Merging it offers the update to installed sites.
