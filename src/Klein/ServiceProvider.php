<?php
/**
 * Klein (klein.php) - A fast & flexible router for PHP
 *
 * @author          Chris O'Hara <cohara87@gmail.com>
 * @author          Trevor Suarez (Rican7) (contributor and v2 refactorer)
 * @author          Domenico Lupinetti (Ostico <ostico@gmail.com>) (contributor and v3 refactorer)
 * @copyright   (c) Chris O'Hara
 * @link            https://github.com/klein/klein.php
 * @license         MIT
 */

declare(strict_types=1);

namespace Klein;

use Klein\DataCollection\DataCollection;
use Klein\Exceptions\LockedResponseException;

/**
 * ServiceProvider
 *
 * Service provider class for handling logic extending between
 * a request's data and a response's behavior
 *
 * @property mixed $name
 */
class ServiceProvider
{

    /**
     * Class properties
     */

    /**
     * The Request instance containing HTTP request data and behaviors
     *
     * @type ?Request
     */
    protected ?Request $request = null;

    /**
     * The Response instance containing HTTP response data and behaviors
     *
     * @type ?AbstractResponse
     */
    protected ?AbstractResponse $response = null;

    /**
     * The id of the current PHP session
     *
     * @type string|false
     */
    protected string|false $session_id = false;

    /**
     * The view layout
     *
     * @type ?string
     */
    protected ?string $layout = null;

    /**
     * The view to render
     *
     * @type ?string
     */
    protected ?string $view = null;

    /**
     * Shared data collection
     *
     * @type DataCollection
     */
    protected DataCollection $shared_data;


    /**
     * Methods
     */

    /**
     * Constructor
     *
     * @param Request|null $request Object containing all HTTP request data and behaviors
     * @param AbstractResponse|null $response Object containing all HTTP response data and behaviors
     */
    public function __construct(?Request $request = null, ?AbstractResponse $response = null)
    {
        // Bind our objects
        $this->bind($request, $response);

        // Instantiate our shared data collection
        $this->shared_data = new DataCollection();
    }

    /**
     * Bind object instances to this service
     *
     * @param Request|null $request Object containing all HTTP request data and behaviors
     * @param AbstractResponse|null $response Object containing all HTTP response data and behaviors
     *
     * @return static
     */
    public function bind(?Request $request = null, ?AbstractResponse $response = null): static
    {
        // Keep references
        $this->request = $request ?: $this->request;
        $this->response = $response ?: $this->response;

        return $this;
    }

    /**
     * Returns the shared data collection object
     *
     * @return DataCollection
     */
    public function sharedData(): DataCollection
    {
        return $this->shared_data;
    }

    /**
     * Get the current session's ID
     *
     * This will start a session if the current session id is null
     *
     * @return string|false
     */
    public function startSession(): false|string
    {
        if (session_id() === '') {
            // Attempt to start a session
            session_start();

            $this->session_id = session_id();
        }

        return $this->session_id;
    }

    /**
     * Stores a flash message of $type
     *
     * @param string $msg The message to flash
     * @param ?string $type The flash message type
     * @param array<string|null> $params Optional params to be parsed by Markdown
     *
     * @return void
     */
    public function flash(string $msg, ?string $type = 'info', array $params = []): void
    {
        $this->startSession();
        if (!isset($_SESSION['__flashes'])) {
            $_SESSION['__flashes'] = [$type => []];
        } elseif (!isset($_SESSION['__flashes'][$type])) {
            $_SESSION['__flashes'][$type] = [];
        }
        $_SESSION['__flashes'][$type][] = $this->markdown($msg, $params);
    }


    /**
     * Flash an informational message with optional parameters
     *
     * @param string $msg The message to be flashed
     * @param array<string|null> $params Optional associative array of parameters for the message
     *
     * @return void
     */
    public function flashInfo(string $msg, array $params = []): void
    {
        $this->flash($msg, 'info', $params);
    }

    /**
     * Returns and clears all flashes of the optional $type
     *
     * @param string|null $type The name of the flash message type
     *
     * @return array<string, string[]>
     */
    public function flashes(?string $type = null): array
    {
        $this->startSession();

        if (!isset($_SESSION['__flashes'])) {
            return [];
        }

        if (null === $type) {
            $flashes = $_SESSION['__flashes'];
            unset($_SESSION['__flashes']);
        } else {
            $flashes = [];
            if (isset($_SESSION['__flashes'][$type])) {
                $flashes = $_SESSION['__flashes'][$type];
                unset($_SESSION['__flashes'][$type]);
            }
        }

        return $flashes;
    }

    /**
     * Render a text string as Markdown
     *
     * Supports basic Markdown syntax (bold, italic, links).
     * The input string is HTML-escaped before conversion to prevent XSS.
     * Dangerous URL schemes (javascript:, data:, vbscript:) are blocked in links.
     *
     * @param string $str The text string to parse
     * @param array<mixed> $args Optional arguments to be substituted into the string
     * @return string
     */
    public static function markdown(string $str, array $args = []): string
    {
        // 1. Escape the raw template string FIRST to neutralize any injected HTML
        $str = htmlspecialchars($str, ENT_QUOTES, 'UTF-8');

        // 2. Apply Markdown-to-HTML conversions on the now-safe string
        $md = [
            '/\*\*([^\*]++)\*\*/' => '<strong>$1</strong>',
            '/\*([^\*]++)\*/' => '<em>$1</em>',
        ];
        $str = preg_replace(array_keys($md), $md, $str) ?? $str;

        // 3. Convert Markdown links with dangerous-scheme blocklist
        $str = preg_replace_callback(
            '/\[([^]]++)]\(([^)]++)\)/',
            static function (array $matches): string {
                $text = $matches[1];
                $url = $matches[2];

                // Decode HTML entities to check the real URL value
                $decodedUrl = html_entity_decode($url, ENT_QUOTES, 'UTF-8');

                // Block dangerous URL schemes
                if (self::isUnsafeLinkUrl($decodedUrl)) {
                    return $text;
                }

                // Only allow safe URL characters — reject URLs with quotes, spaces, or angle brackets
                if (preg_match('/["\'<>\s]/', $decodedUrl)) {
                    return $text;
                }

                return '<a href="' .
                    htmlspecialchars($decodedUrl, ENT_QUOTES, 'UTF-8') .
                    '" rel="noopener noreferrer">' .
                    $text .
                    '</a>';
            },
            $str
        ) ?? $str;

        // 4. Encode args for safe HTML insertion
        foreach ($args as &$arg) {
            $arg = htmlentities((string)($arg ?? ''), ENT_QUOTES, 'UTF-8');
        }

        // 5. Substitute args via vsprintf
        if (!empty($args)) {
            $str = vsprintf($str, $args);

            // 6. An arg can become a link URL ("[x](%s)"), after step 3 checked it. Check the links again
            //    and keep only the text of an unsafe one.
            $str = preg_replace_callback(
                '~<a href="([^"]*+)" rel="noopener noreferrer">(.*?)</a>~s',
                static fn(array $matches): string => self::isUnsafeLinkUrl(
                    html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8')
                ) ? $matches[2] : $matches[0],
                $str
            ) ?? $str;
        }

        return $str;
    }

    /**
     * A dangerous scheme (javascript:, data:, vbscript:), or a C0 control character or DEL anywhere in
     * the URL. Browsers strip those characters (e.g. "\x01javascript:"), which would let a dangerous
     * scheme slip past the scheme check.
     */
    private static function isUnsafeLinkUrl(string $url): bool
    {
        return preg_match('/^\s*(javascript|data|vbscript)\s*:/i', $url) === 1
            || preg_match('/[\x00-\x1F\x7F]/', $url) === 1;
    }

    /**
     * Escapes a string for UTF-8 HTML displaying
     *
     * This is a quick macro for escaping strings designed
     * to be shown in a UTF-8 HTML environment. Its options
     * are otherwise limited by design
     *
     * @param string $str The string to escape
     * @param int $flags A bitmask of `htmlentities()` compatible flags
     *
     * @return string
     */
    public static function escape(string $str, int $flags = ENT_QUOTES): string
    {
        return htmlentities($str, $flags, 'UTF-8');
    }

    /**
     * Redirects the request to the current URL
     *
     * @return static
     * @throws LockedResponseException If the response is locked
     */
    public function refresh(): static
    {
        assert($this->response !== null);
        assert($this->request !== null);

        $this->response->redirect(
            $this->request->uri()
        );

        return $this;
    }

    /**
     * Redirects the request back to the referrer
     *
     * @return static
     * @throws LockedResponseException If the response is locked
     */
    public function back(): static
    {
        assert($this->request !== null);
        assert($this->response !== null);

        $referer = $this->request->server()->get('HTTP_REFERER');

        if (null !== $referer) {
            $this->response->redirect($referer);
        } else {
            $this->refresh();
        }

        return $this;
    }

    /**
     * Get (or set) the view's layout
     *
     * Simply calling this method without any arguments returns the current layout.
     * Calling with an argument, however, sets the layout to what was provided by the argument.
     *
     * @param ?string $layout The layout of the view
     *
     * @return string|null|static
     */
    public function layout(?string $layout = null): string|null|static
    {
        if (null !== $layout) {
            $this->layout = $layout;

            return $this;
        }

        return $this->layout;
    }

    /**
     * Renders the current view
     *
     * @return void
     */
    public function yieldView(): void
    {
        require $this->view;
    }

    /**
     * Renders a view + optional layout
     *
     * @param string $view The view to render
     * @param array<string, mixed> $data The data to render in the view
     *
     * @return void
     * @throws LockedResponseException If the response is locked
     */
    public function render(string $view, array $data = []): void
    {
        $original_view = $this->view;

        if (!empty($data)) {
            $this->shared_data->merge($data);
        }

        $this->view = $view;

        if (null === $this->layout) {
            $this->yieldView();
        } else {
            require $this->layout;
        }

        if (null !== $this->response && false !== $this->response->chunked) {
            $this->response->chunk();
        }

        // restore state for parent render()
        $this->view = $original_view;
    }

    /**
     * Renders a view without a layout
     *
     * @param string $view The view to render
     * @param array<string, mixed> $data The data to render in the view
     *
     * @return void
     * @throws LockedResponseException
     */
    public function partial(string $view, array $data = []): void
    {
        $layout = $this->layout;
        $this->layout = null;
        $this->render($view, $data);
        $this->layout = $layout;
    }

    /**
     * Add a custom validator for our validation method
     *
     * @param string $method The name of the validator method
     * @param callable $callback The callback to perform on validation
     *
     * @return void
     */
    public function addValidator(string $method, callable $callback): void
    {
        Validator::addValidator($method, $callback);
    }

    /**
     * Start a validator chain for the specified string
     *
     * @param string|null $string $string The string to validate
     * @param string|null $err The custom exception message to throw
     *
     * @return Validator
     */
    public function validate(?string $string, ?string $err = null): Validator
    {
        return new Validator($string, $err);
    }

    /**
     * Start a validator chain for the specified parameter
     *
     * @param string|null $param The name of the parameter to validate
     * @param string|null $err The custom exception message to throw
     *
     * @return Validator
     */
    public function validateParam(?string $param, ?string $err = null): Validator
    {
        assert($this->request !== null);

        $value = $param !== null ? $this->request->param($param) : null;
        // An array (e.g. "?id[]=1") has no string form: casting it gives "Array" (with a warning),
        // and that string would be validated. Validate null instead.
        return $this->validate($value !== null && !is_array($value) ? (string)$value : null, $err);
    }


    /**
     * Magic "__isset" method
     *
     * Allows the ability to arbitrarily check the existence of shared data
     * from this instance while treating it as an instance property
     *
     * @param string $key The name of the shared data
     *
     * @return boolean
     */
    public function __isset(string $key)
    {
        return $this->shared_data->exists($key);
    }

    /**
     * Magic "__get" method
     *
     * Allows the ability to arbitrarily request shared data from this instance
     * while treating it as an instance property
     *
     * @param string $key The name of the shared data
     *
     * @return string
     */
    public function __get(string $key)
    {
        return $this->shared_data->get($key);
    }

    /**
     * Magic "__set" method
     *
     * Allows the ability to arbitrarily set shared data from this instance
     * while treating it as an instance property
     *
     * @param string $key The name of the shared data
     * @param mixed $value The value of the shared data
     *
     * @return void
     */
    public function __set(string $key, mixed $value)
    {
        $this->shared_data->set($key, $value);
    }

    /**
     * Magic "__unset" method
     *
     * Allows the ability to arbitrarily remove shared data from this instance
     * while treating it as an instance property
     *
     * @param string $key The name of the shared data
     *
     * @return void
     */
    public function __unset(string $key)
    {
        $this->shared_data->remove($key);
    }
}
