![JoomGallery Article Package - Editor button, content plugin and media field in one package](documentation/joomgallery-article-package-logo.png)

# JoomGallery Article Package
Use your [JoomGallery](https://www.joomgalleryfriends.net/) 4 images and categories in Joomla articles.  
One package with an editor button, a content plugin and a media form field. One version number, one update server.

![The JoomGallery button in the editor, with the images of JoomGallery](documentation/editor-button.jpg)

## Features

 - **Editor button**: choose images or categories from JoomGallery in the article editor and insert them as a tag or as an article image
   - Image type, width, height, alignment, link and caption
   - Category tags with subcategories, several categories, sort, direction, top, shuffle, limit and columns
   - Upload images and create categories without leaving the editor
 - **Content plugin**: shows the tags `{joomgallery}` and `{joomgallerycat}` as images and galleries in your articles
 - **Media form field**: a "Choose from JoomGallery" button for the Intro Image and Full Article Image of an article, in the backend and in frontend editing
 - Images are referenced by their ID: move a photo to another category later and the articles keep working
 - Installs in one go and enables the three plugins
 - Translated into English, Dutch, German, French, Italian, Polish, Swedish and Persian

![A JoomGallery category shown in an article](documentation/content-plugin-result.jpg)

## Requirements
JoomGallery 4, Joomla 5 or 6 and PHP 8.1 or newer.

## Install
Download `pkg_joomgalleryarticle-<version>.zip` from the [releases](https://github.com/Tazzios/JoomGallery-Article-Package/releases) and install it via System, Install, Extensions. Updates come through the Joomla update list.

## Documentation
See the [wiki](https://github.com/Tazzios/JoomGallery-Article-Package/wiki) for the editor button, the tags and their options, and the media form field.

## Examples

 - Insert one image: `{joomgallery:12 type=thumbnail}`
 - Show a category: `{joomgallerycat:3}`
 - Show the 6 newest images of two categories: `{joomgallerycat:3,5 sort=date dir=desc limit=6}`

## What is in the package

| Plugin | Folder |
| --- | --- |
| JoomGallery editor button (`editors-xtd/joomgallery`) | `src/plg_editors-xtd_joomgallery` |
| JoomGallery content plugin (`content/joomgallery`) | `src/plg_content_joomgallery` |
| JoomGallery media form field (`system/joommediaformfield`) | `src/plg_system_joommediaformfield` |

The three plugins have the version number of the package and no update server of their own.

## Development

Build the package (needs Node.js 18 or newer, no packages):

```
node tools/release.js build
```

The result is `dist/pkg_joomgalleryarticle-<version>.zip`.

Release:

1. Add the changes under `Unreleased` in `changelog.md`.
2. Run the workflow **Release** with a version, for example `1.0.0`: it sets the version, builds the package from `src/` and creates the GitHub release.
3. Test the zip, then run **Offer update to existing installs**. It opens a pull request that adds the version to `updates.xml` and `changelog.xml`. Merging it offers the update to installed sites.
