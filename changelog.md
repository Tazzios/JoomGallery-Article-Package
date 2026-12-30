Unreleased  
Fixed: Tasks plugin: JoomGallery 3 to 4 keeps a link to a category a category link (view=category) and keeps type=thumbnail or original in links  
Fixed: Content plugin: a link with type=thumbnail or original (joomgallery:12 type=original) goes to that image file instead of the home page  
New: Tasks plugin: JoomGallery 3 options without an equivalent (adjust) are counted in the report  
New: Content plugin: with legacy tags accepted, catlink=1 links to the category of the image  
Changed: Tasks plugin: Link conversion keeps the class of an image in the tag (class=a,b) and puts it back on the img  
New: Scheduled tasks plugin: Link conversion and Unpublish unused images  
Fixed: Tasks plugin: Link conversion also converts joomplu:12 in links and alt texts  
New: Media form field: new plugin setting Image Type "Let the user choose" adds an image type list to the picker, like the editor button; types made in JoomGallery are included  
Fixed: Content plugin: legacy joomplu: tags are accepted in links and alt texts, also for images that are not allowed to be viewed  
Fixed: Content plugin: with legacy tags accepted, JoomGallery image URLs with type=thumb, orig or img are converted to the real type  

v1.1.1 December 2026  

Fixed: Content plugin: the default Places and Notify events settings (comma separated in the XML) are now read as lists, so tags are replaced and notifications are sent after a fresh install  
New: Content plugin: image tag option class, for example {joomgallery:12 class=border,shadow}  

v1.1.0 December 2026  
Security: Content plugin: image titles are escaped in the alt attribute and in the figcaption (stored XSS); editor button escapes more characters and limits the type name  
Security: Content plugin: visitors only see images and categories they may view (published and access level checked)  
Security: Media form field: the AJAX endpoint checks user rights and image visibility, the token is sent via POST, and error messages are escaped  
Security: Content plugin: type whitelist, JSON escaping, and the inline script is added only once  
Changed: Technical package identifier pkg_joomgalleryarticle is now pkg_joomgarticle (display name stays JoomGallery Article Package)  
Changed: Content plugin: tags are only replaced in allowed places, set by checkboxes, Other places (advanced) and a maximum number of tags per page  
Changed: Content plugin: separate messages for missing, no access and failed images and categories  
Changed: Content plugin: category images are limited for performance  
Changed: Content plugin settings: explanations use the Toggle Inline Help  
New: Content plugin: problems with a tag are reported to administrators as private messages, with settings.  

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
