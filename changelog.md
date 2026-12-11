Unreleased  
New: JoomGallery Article Package (pkg_joomgalleryarticle): the JoomGallery editor button, the JoomGallery content plugin and the JoomGallery media form field in one package, with their source in this repository, one version number and one update server  
New: The package needs JoomGallery 4, Joomla 5 or 6 and PHP 8.1 or newer and enables the three plugins when it is installed  
Changed: The three plugins have the version of the package and no update server of their own. Updates come through the package  
Changed: The three plugins use the namespace Tazzios\Plugin\<Group>\<Name>, author Tazzios and the license GPL version 3 or later  
Changed: Editor button: it is called JoomGallery now (plugin editors-xtd/joomgallery, language keys PLG_EDITORSXTD_JOOMGALLERY_*). Remove the old JoomBu plugin (editors-xtd/joombu) by hand after installing the package  
New: Editor button: insert several images or categories at once, as a JoomGallery 4 tag or as an article image, with size, alignment, width, height, link and caption  
New: Editor button: category tag with subcategories, several categories, sort, dir, top, shuffle, limit, columns and image type  
New: Editor button: link around the selected text, own image types of JoomGallery, remembered filter, settings in tabs, 8 languages  
Changed: Editor button: the No image and No category buttons are hidden in the dialog  
New: Content plugin: category tag options subcats, sort, dir, top, shuffle, limit and type, and several categories in one tag, {joomgallerycat:3,5,7}  
New: Content plugin: image tag options width and height, and own image types of JoomGallery (an unknown type gives detail)  
New: Content plugin: translations in German, French, Italian, Polish, Swedish and Persian  
Fixed: Content plugin: image titles are escaped in the alt text  
Fixed: Content plugin: sort, top and limit work on all images of the category, not only on the first page  
New: Media form field: button "Choose from JoomGallery" in the Intro Image and Full Article Image fields (backend and frontend), with the JoomGallery image picker and an image type option  
New: Media form field: English and Dutch language files  
Removed: Media form field: override of the Joomla 3 core media field  

Older history: before this package the three plugins had their own versions.  
Editor button (JoomBu): v4.0.0 December 2026 - Joomla 5 and 6 plugin structure, the button opens the JoomGallery 4 image selector in a Joomla dialog, inserts the selected image as an image tag, newest image first, upload images and create categories from the dialog. v3.2.1 2019 - prevent conflicts when using multiple MiniJooms on the same page.  
Content plugin: v1.2.0 December 2026 - php-cs-fixer, PHPUnit tests, Joomla naming (Content - JoomGallery, plg_content_joomgallery), Dutch translation, several options separated by spaces, type=image is the detail size, typo fixes in error handling. v1.1 2024 - based on mastervanleeuwen/JoomGalleryPlugin.  
Media form field: v1.0 May 2016 - button in the Joomla 3 media field to select images from JoomGallery 3.  
