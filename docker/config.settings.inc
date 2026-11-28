// Settings for the container image, inserted into config.php when the image is built.
// Secrets are read from the environment at run time and are never written into the image.
$DBTYPE = "mysql";
$DBHOST = getenv('DB_HOST');
$DBNAME = getenv('DB_NAME');
$DBUSER = getenv('DB_USER');
$DBPASS = getenv('DB_PASSWORD');
// The address people open the site by, such as https://tree.example.org/. Links in mail are built from it.
// Without it no password link is mailed: the only other source is the request, which can name any address.
$PGV_SITE_URL = (string) getenv('SITE_URL');
// Outgoing mail goes through the SMTP server named in the environment. The image has no mail program of its
// own, so without SMTP_HOST nothing is sent: no password links, no messages.
$PGV_SMTP_HOST = (string) getenv('SMTP_HOST');
$PGV_SMTP_ACTIVE = $PGV_SMTP_HOST !== '';
$PGV_SMTP_PORT = getenv('SMTP_PORT') ?: '587';
// "tls" (the connection is encrypted after it is opened, usual on port 587), "ssl" (from the start, usual on
// port 465), or "none".
$PGV_SMTP_SSL = getenv('SMTP_SECURITY') ?: 'tls';
$PGV_SMTP_AUTH_USER = (string) getenv('SMTP_USER');
$PGV_SMTP_AUTH_PASS = (string) getenv('SMTP_PASSWORD');
$PGV_SMTP_AUTH = $PGV_SMTP_AUTH_USER !== '';
// The address the site's own mail comes from. Mail servers seldom take mail from an address that is not theirs.
$PGV_MAIL_FROM = (string) getenv('MAIL_FROM');
$USE_REGISTRATION_MODULE = false;
$PGV_MEMORY_LIMIT = "256M";
$CONFIGURED = true;
