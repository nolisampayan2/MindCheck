# Creative Journal private storage

Creative Journal PNG files must be stored outside Apache's document root. The
application does not fall back to a web-accessible directory when configuration
is missing or invalid.

For local XAMPP development:

1. Create a dedicated directory outside `C:\xampp\htdocs`, for example
   `C:\xampp\mindcheck-private\journal-drawings`.
2. Grant the Windows account running Apache read, write, create, rename, and
   delete access only to that directory.
3. In the Apache configuration used by the local MindCheck installation, add:

   ```apache
   SetEnv MINDCHECK_DRAWING_STORAGE_DIR "C:/xampp/mindcheck-private/journal-drawings"
   ```

4. Restart Apache through the elevated XAMPP Control Panel.

Do not place credentials in this variable. It is an absolute server-side path,
not a URL, and must never point inside `htdocs`. Production deployments should
use an equivalent private, application-controlled directory with least-privilege
filesystem permissions. Database records store only randomized opaque PNG names,
never absolute paths.
