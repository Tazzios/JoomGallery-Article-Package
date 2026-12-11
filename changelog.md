Unreleased  
New: JoomGallery Article Package (pkg_joomgalleryarticle): the JoomGallery editor button, the JoomGallery content plugin and the JoomGallery media form field in one package, with their source in this repository, one version number and one update server  
New: The package needs JoomGallery 4, Joomla 5 or 6 and PHP 8.1 or newer and enables the three plugins when it is installed  
Changed: The three plugins have the version of the package and no update server of their own. Updates come through the package  
Changed: The three plugins use the namespace Tazzios\Plugin\<Group>\<Name>, author Tazzios and the license GPL version 3 or later  
Changed: Editor button: it is called JoomGallery now (plugin editors-xtd/joomgallery, language keys PLG_EDITORSXTD_JOOMGALLERY_*). Remove the old JoomBu plugin (editors-xtd/joombu) by hand after installing the package  
New: Editor button: select several images or categories at once and insert them in one go  
New: Editor button: image size and alignment chosen in a bar below the list, also in the plugin settings  
New: Editor button: insert images as a JoomGallery 4 tag or as an article image, with alignment, width and height (a number is pixels, px % em rem vw vh also work), link on/off and caption  
New: Editor button: insert a category tag with subcategories, several categories, sorting, direction, top, shuffle, limit, columns and image type  
New: Editor button: insert a link to an image or category around the selected editor text  
New: Editor button: image types are read from the JoomGallery settings, so own image types can be used  
New: Editor button: remember the filter of the image list while editing an article (setting)  
New: Editor button: plugin settings in tabs for images and categories, with default selection settings for categories  
New: Editor button: complete language files for en-GB, nl-NL, de-DE, fr-FR, it-IT, pl-PL, sv-SE and fa-IR  
Changed: Editor button: the No image and No category buttons are hidden in the dialog  
New: Content plugin: translations in German, French, Italian, Polish, Swedish and Persian  
New: Content plugin: several categories in one tag, {joomgallerycat:3,5,7}  
New: Content plugin: category tag option subcats=1 includes the images of all subcategories  
New: Content plugin: category tag options sort (ordering, title, date, created, id, hits, downloads, random) and dir (asc, desc)  
New: Content plugin: category tag options top (first X of the sorted list) and shuffle, limit shows Y of them  
New: Content plugin: category tag option type (thumbnail, detail, original or an own image type of JoomGallery)  
New: Content plugin: image tag options width and height  
Changed: Content plugin: own image types of JoomGallery also work in the image tag, an unknown type gives detail  
Fixed: Content plugin: image titles are escaped in the alt text  
Fixed: Content plugin: sort, top and limit work on all images of the category, not only on the first page that JoomGallery loads  
New: Media form field: button "Choose from JoomGallery" next to Select in the Intro Image and Full Article Image fields, backend and frontend editing  
New: Media form field: uses the image picker of JoomGallery (thumbnails, search, category filter, pages)  
New: Media form field: the chosen image goes into the core media field with width and height, so preview and output keep working  
New: Media form field: option for the image type: detail (default), original or thumbnail  
New: Media form field: English and Dutch language files  
Removed: Media form field: override of the Joomla 3 core media field  

Older history: before this package the three plugins had their own versions.  
Editor button (JoomBu): v4.0.0 December 2026 - Joomla 5 and 6 plugin structure, the button opens the JoomGallery 4 image selector in a Joomla dialog, inserts the selected image as an image tag, newest image first, upload images and create categories from the dialog. v3.2.1 2019 - prevent conflicts when using multiple MiniJooms on the same page.  
Content plugin: v1.2.0 December 2026 - php-cs-fixer, PHPUnit tests, Joomla naming (Content - JoomGallery, plg_content_joomgallery), Dutch translation, several options separated by spaces, type=image is the detail size, typo fixes in error handling. v1.1 2024 - based on mastervanleeuwen/JoomGalleryPlugin.  
Media form field: v1.0 May 2016 - button in the Joomla 3 media field to select images from JoomGallery 3.  
