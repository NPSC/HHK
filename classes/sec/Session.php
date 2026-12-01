<?php
namespace HHK\sec;

use HHK\Config\Env;

/**
 * session.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2010-2017 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/*
    Use the static method getInstance to get the object.
*/

class Session
{
    const SESSION_STARTED = TRUE;
    const SESSION_NOT_STARTED = FALSE;

    // Session key that records which site the session belongs to
    private const SITE_BINDING = 'hhkSiteBinding';

    // Furthest ahead SESSION_GRACE_UNTIL can be, in seconds. Later values are ignored,
    // so a typo can't leave the grace period open.
    private const MAX_GRACE = 86400;

    // The state of the session
    private bool $sessionState = self::SESSION_NOT_STARTED;

    // THE only instance of the class
    private static Session $instance;


    // Empty Constructor
    private function __construct() {}


    /**
    *    Returns THE instance of 'Session'.
    *    The session is automatically initialized if it wasn't.
    *
    *    @return Session
    **/
    public static function getInstance(): Session
    {
        if (!isset(self::$instance))
        {
            self::$instance = new self;
        }

        self::$instance->startSession();

        return self::$instance;
    }


    /**
    *    (Re)starts the session.
    *
    *    @return    bool    TRUE if the session has been initialized, else FALSE.
    **/

    public function startSession(): bool
    {
        if ( $this->sessionState == self::SESSION_NOT_STARTED || session_status() !== PHP_SESSION_ACTIVE)
        {
            // Session was closed (session_write_close) and output has begun, e.g. a streamed download.
            // It can't be restarted now; $_SESSION still holds the closed session's data for reads.
            if (headers_sent()) {
                return $this->sessionState = self::SESSION_NOT_STARTED;
            }


            ini_set( 'session.cookie_httponly', 1 );
            session_name($this->getSessionName());
            $this->sessionState = session_start();

            if ($this->sessionState === self::SESSION_STARTED) {
                $this->bindToSite();
            }
        }

        return $this->sessionState;
    }

    /**
    *    Makes sure the open session was created by this site.
    *
    *    PHP looks up session data by ID only, not by cookie name. When sites share a
    *    session.save_path, another site's session ID sent in this site's cookie would
    *    otherwise bring that site's login and role with it.
    *
    *    A session that fails the check is left as it was and replaced with a new, empty one.
    *
    *    This has to run before Login::initHhkSession(), which replaces the session's
    *    database details with this site's.
    *
    *    @return    void
    **/
    private function bindToSite(): void
    {
        $site = $this->getSiteBinding();

        if ($_SESSION !== [] && $this->isFromThisSite($site) === false) {

            // Close without saving, so the other site's session isn't changed.
            session_abort();
            $_SESSION = [];
            $this->sessionState = self::SESSION_NOT_STARTED;

            // Setting a new ID stops session_start() from using the one in the cookie.
            $newId = session_create_id();

            if ($newId === false || session_id($newId) === false || session_start() === false || $_SESSION !== []) {
                throw new \RuntimeException('Unable to start a new session.');
            }

            $this->sessionState = self::SESSION_STARTED;
        }

        $_SESSION[self::SITE_BINDING] = $site;
    }

    /**
    *    Checks that the open session, which isn't empty, was created by this site.
    *
    *    The site binding isn't enough by itself. A site still running code from before
    *    the binding was added keeps it when someone logs in there, so a session can have
    *    this site's binding and another site's login. Logging in always saves that site's
    *    database details, so those have to match too.
    *
    *    @param    string    $site    This site's binding.
    *    @return    bool
    **/
    private function isFromThisSite(string $site): bool
    {
        $binding = $_SESSION[self::SITE_BINDING] ?? null;
        $dbUrl = $_SESSION['databaseURL'] ?? null;
        $dbName = $_SESSION['databaseName'] ?? null;

        $sameDb = $dbUrl === Env::get('DB_URL') && $dbName === Env::get('DB_SCHEMA');

        if ($binding === null) {
            // From before the binding was added
            return $sameDb && $this->inGracePeriod();
        }

        // Database details aren't saved until initHhkSession(), which runs before login
        $noDbYet = $dbUrl === null && $dbName === null && empty($_SESSION['logged']);

        return $binding === $site && ($sameDb || $noDbYet);
    }

    /**
    *    Whether sessions from before the site binding was added are still accepted.
    *    SESSION_GRACE_UNTIL is a Unix timestamp in seconds. If it's missing, invalid,
    *    in the past or too far ahead, they aren't.
    *
    *    @return    bool
    **/
    private function inGracePeriod(): bool
    {
        $until = Env::get('SESSION_GRACE_UNTIL');

        if (ctype_digit($until) === false) {
            return false;
        }

        $remaining = (int) $until - time();

        return $remaining > 0 && $remaining <= self::MAX_GRACE;
    }

    /**
    *    Regenerates the session's ID.
    *
    *    @return    bool    TRUE if the session id is regenerated, else FALSE.
    **/
    public function regenSessionId() {
        return session_regenerate_id();
    }


    /**
    *    Stores datas in the session.
    *    Example: $instance->foo = 'bar';
    *
    *    @param    $name    Name of the data.
    *    @param    $value    Your data.
    *    @return    void
    **/

    public function __set( $name , $value )
    {
        $_SESSION[$name] = $value;
    }


    /**
    *    Gets datas from the session.
    *    Example: echo $instance->foo;
    *
    *    @param    $name    Name of the data to get.
    *    @return    mixed    Data stored in session.
    **/

    public function __get( $name )
    {
        if ( isset($_SESSION[$name]))
        {
            return $_SESSION[$name];
        }
    }


    public function __isset( $name )
    {
        return isset($_SESSION[$name]);
    }


    public function __unset( $name )
    {
        unset( $_SESSION[$name] );
    }


    /**
     * Summary of destroy
     * @param bool $delCookie
     * @return void
     */
    public function destroy($delCookie = FALSE)
    {
        if ( $this->sessionState == self::SESSION_STARTED ) {
            $this->sessionState = !session_destroy();

        } else if (headers_sent() === FALSE) {
            // Not session_start(): that would skip the site check, and could
            // open and delete another site's session.
            if ($this->startSession()) {
                $_SESSION = array();
                $this->sessionState = !session_destroy();
            }
        }

        if ($delCookie && ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
    }

    /**
     * Session cookie name, prefixed with the schema name so sites sharing a
     * domain don't share sessions.
     * @return string
     */
    private function getSessionName(): string
    {
        return strtoupper(Env::get('DB_SCHEMA')) . 'HHKSESSION';
    }

    /**
     * Identifies this site by its database. Always read from .env, never from
     * the session, since the session is what's being checked.
     * @return string
     */
    private function getSiteBinding(): string
    {
        return hash('sha256', Env::get('DB_URL') . '|' . Env::get('DB_SCHEMA'));
    }
}
