# Denying web access to `xoops_lib` and `xoops_data`

`xoops_lib` (libraries, Protector, module back ends) and `xoops_data` (configuration, caches, keys) must never be served. The strongest protection is to move both folders outside the document root and point `XOOPS_PATH` and `XOOPS_VAR_PATH` at them; the installer asks for both paths.

When they stay inside the document root, the web server has to refuse every request under them. The `index.php` files in those folders are not enough: they answer a request for the folder, not a request for a known file name inside it.

## Apache

Nothing to do. Both folders ship an `.htaccess` that denies access on Apache 2.4 (`Require all denied`) and on 2.2 (`Deny from all`). `AllowOverride` must permit it (`AllowOverride All` or at least `AuthConfig Limit`).

## Nginx

Nginx ignores `.htaccess`. Add this inside the `server` block, above the location that passes `.php` files to PHP:

```nginx
location ^~ /xoops_lib/  { deny all; }
location ^~ /xoops_data/ { deny all; }
```

`^~` stops Nginx from looking at the regular-expression locations, so a request for a `.php` file under these folders is refused as well and never reaches PHP. If XOOPS is installed in a subfolder, put that folder in front of both paths.

## IIS

IIS ignores `.htaccess`. Add the two folders as hidden segments in the `web.config` of the site root:

```xml
<configuration>
  <system.webServer>
    <security>
      <requestFiltering>
        <hiddenSegments>
          <add segment="xoops_lib" />
          <add segment="xoops_data" />
        </hiddenSegments>
      </requestFiltering>
    </security>
  </system.webServer>
</configuration>
```

IIS then answers 404 for any URL that has one of these names as a path segment.

## How to check

Request a file that exists and is not PHP, for example:

```text
https://example.com/xoops_lib/vendor/composer/installed.json
https://example.com/xoops_data/readme.txt
```

Both must be refused (403 on Apache and Nginx, 404 on IIS). Do not test with a PHP file: an empty page with status 200 means PHP ran the file, so nothing was denied. A 500 on Apache means the `.htaccess` holds a directive the server does not know, which is a configuration error to fix, not a protection.

The Apache rules were checked on Apache 2.4. The Nginx and IIS rules above follow each server's documentation and were not run against a XOOPS site when this page was written; check them on your server with the two requests above.
