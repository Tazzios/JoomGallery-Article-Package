Unreleased  
Security: Content plugin: image titles are escaped in the alt attribute and in the figcaption (stored XSS); editor button escapes more characters and limits the type name  
Security: Content plugin: visitors only see images and categories they may view (published and access level checked)  
Security: Media form field: the AJAX endpoint checks user rights and image visibility, the token is sent via POST, and error messages are escaped  
Security: Content plugin: type whitelist, JSON escaping, and the inline script is added only once  
Changed: Technical package identifier pkg_joomgalleryarticle is now pkg_joomgarticle (display name stays JoomGallery Article Package)  
Changed: Content plugin: tags are only replaced in allowed places, set by checkboxes, Other places (advanced) and a maximum number of tags per page  
Changed: Content plugin: errors and missing images show a fixed message to visitors; details go to the log file  
Changed: Content plugin: category images are limited for performance (at most 200 images are loaded per category tag)  
Changed: Content plugin: maximum number of tags per page (default 50) applies to image, title and category tags  
Changed: Content plugin settings: explanations use the standard Joomla inline help (Toggle Inline Help), with a tip at the top of both tabs  
Changed: Content plugin: the legacy tags option explains that it is for old JoomGallery 3 tags such as {joomplu:12}  
New: Content plugin: problems with a tag are reported to administrators as private messages, with settings for events, recipients, hours between reports and maximum per day  
New: Content plugin: logging to plg_content_joomgallery.php  
New: Translations of the new content plugin strings in all languages  

v1.0.1 December 2026  
Fixed: Media form field: the media plugin now stores the JoomGallery image reference instead of the file path  
Changed: Editor button: tag options always use spaces instead of |  
Changed: Editor button: image alt text is now dynamic tag

v1.0.0 December 2026  
New: Editor button: insert several images or categories at once, as a JoomGallery 4 tag or as an article image, with size, alignment, width, height, link and caption  
New: Editor button: category tag with subcategories, several categories, sort, dir, top, shuffle, limit, columns and image type  
New: Editor button: link around the selected text, own image types of JoomGallery, remembered filter, settings in tabs  
New: Content plugin: category tag options subcats, sort, dir, top, shuffle, limit and type, and several categories in one tag  
New: Content plugin: image tag options width and height, and own image types of JoomGallery (an unknown type gives detail)  
New: Translations of the three plugins in German, French, Italian, Polish, Swedish and Persian (and English and Dutch)  
Fixed: Content plugin: image titles are escaped in the alt text  
Fixed: Content plugin: sort, top and limit work on all images of the category, not only on the first page  
New: Media form field: button "Choose from JoomGallery" in the Intro Image and Full Article Image fields (backend and frontend), with the JoomGallery image picker and an image type option  

Older history: before this package the three plugins had their own versions.  
Editor button (JoomBu): v4.0.0 December 2026 - Joomla 5 and 6 plugin structure, the button opens the JoomGallery 4 image selector in a Joomla dialog, inserts the selected image as an image tag, newest image first, upload images and create categories from the dialog. v3.2.1 2019 - prevent conflicts when using multiple MiniJooms on the same page.  
Content plugin: v1.2.0 December 2026 - php-cs-fixer, PHPUnit tests, Joomla naming (Content - JoomGallery, plg_content_joomgallery), Dutch translation, several options separated by spaces, type=image is the detail size, typo fixes in error handling. v1.1 2024 - based on mastervanleeuwen/JoomGalleryPlugin.  
Media form field: v1.0 May 2016 - button in the Joomla 3 media field to select images from JoomGallery 3.  
