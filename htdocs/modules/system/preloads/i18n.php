<?php
/**
 * Wires the Xmf\I18n engine into the legacy request lifecycle (2.8.0).
 *
 * Phase A (core.include.common.language, include/common.php:247) negotiates
 * the active locale from the request (query/cookie/accept-language/config)
 * BEFORE any legacy xoops_loadLanguage() call, writes $xoopsConfig['language']
 * back so every legacy include agrees, and activates a Translation instance.
 *
 * Phase B (core.include.common.auth.success, include/common.php:370)
 * re-negotiates against the now-authenticated user's stored preference (a
 * P3 schema addition — a total no-op on the P2 users table). A divergent
 * preference is persisted, then safe navigation refreshes once; the current
 * response's translation context is never switched halfway through rendering.
 *
 * Total no-op when \Xmf\I18n\Translation is absent (xmf 1.3.x sites): every
 * public method returns immediately without touching $xoopsConfig.
 *
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 */

use Xmf\I18n\Direction;
use Xmf\I18n\LocaleContext;
use Xmf\I18n\Translation;
use Xmf\I18n\Xoops\CachedCatalogLoader;
use Xmf\I18n\Xoops\Negotiation\AcceptLanguageResolver;
use Xmf\I18n\Xoops\Negotiation\EnabledLocales;
use Xmf\I18n\Xoops\Negotiation\LocaleNegotiator;
use Xmf\I18n\Xoops\Negotiation\PostAuthRedirect;
use Xmf\I18n\Xoops\Negotiation\QueryParamResolver;
use Xmf\I18n\Xoops\Negotiation\RequestContext;
use Xmf\I18n\Xoops\Registry\LocaleRegistry;
use Xmf\I18n\Xoops\TranslationFactory;
use Xmf\Request;

/**
 * Class SystemI18nPreload
 *
 * @category  Preload
 * @package   system
 * @author    XOOPS Project (https://xoops.org)
 * @copyright (c) 2000-2026 XOOPS Project (https://xoops.org)
 * @license   GNU GPL 2.0 or later (https://www.gnu.org/licenses/gpl-2.0.html)
 * @link      https://xoops.org
 */
class SystemI18nPreload extends XoopsPreloadItem
{
    /** @var LocaleContext|null the negotiated context; read by class/template.php */
    private static ?LocaleContext $context = null;

    /** @var string the winning resolver's name() (or 'floor') */
    private static string $source = '';

    /** @var bool true when Phase A's candidate came from an explicit ?lang= */
    private static bool $explicit = false;

    /** @var bool true once Phase A has successfully negotiated a context */
    private static bool $active = false;

    /**
     * Phase A — negotiate the active locale before any legacy language load.
     *
     * @param array $args unused
     * @return void
     */
    public static function eventCoreIncludeCommonLanguage($args)
    {
        try {
            if (!class_exists(\Xmf\I18n\Translation::class)) {
                return; // xmf 1.3.x (no Xmf\I18n engine) ⇒ complete no-op
            }

            $xoopsPreload = XoopsPreload::getInstance();

            $request = RequestContext::fromRequest(false);
            $enabled = new EnabledLocales(null, new LocaleRegistry($GLOBALS['xoopsDB'] ?? null));
            // ?lang= is stripped in Phase B, once the user is known (see persistUserLanguage()).
            $negotiator = $request->isAdmin
                ? LocaleNegotiator::adminChain($enabled)
                : LocaleNegotiator::frontendChain($enabled, false);
            if (!$request->isAdmin && self::usesBrowserLanguage()) {
                self::addBrowserLanguage($negotiator, $enabled);
                if (!headers_sent()) {
                    // The same address can now give different languages: tell shared caches.
                    header('Vary: Accept-Language', false);
                }
            }

            // Contributed-resolver seam: modules may addResolver() before negotiation runs.
            // Notification events are NOT part of the negotiation transaction (K-02): a
            // listener exception here must never abort or roll back a successful negotiation.
            self::safeTrigger($xoopsPreload, 'core.i18n.resolvers', [$negotiator]);

            $candidate = $negotiator->negotiate($request);

            self::$context  = $candidate->toContext();
            self::$source   = $candidate->source;
            self::$explicit = $candidate->explicit;

            if (isset($GLOBALS['xoopsConfig']) && is_array($GLOBALS['xoopsConfig'])) {
                $GLOBALS['xoopsConfig']['language'] = self::$context->legacyFolder;
            }

            Translation::setInstance(self::buildTranslation(self::$context));

            self::$active = true;

            self::safeTrigger($xoopsPreload, 'core.i18n.negotiate', [[
                'phase'        => 'A',
                'tag'          => self::$context->tag,
                'legacyFolder' => self::$context->legacyFolder,
                'source'       => self::$source,
                'explicit'     => self::$explicit,
            ]]);
        } catch (\Throwable $e) {
            // Non-fatal: an i18n negotiation problem must never white-screen the
            // site or touch $xoopsConfig. Emit a generic warning for the error
            // handler and keep the exception detail in the debug log only, so
            // internals are never leaked into displayed warning text.
            trigger_error('SystemI18nPreload Phase A negotiation failed.', E_USER_WARNING);
            if (isset($GLOBALS['xoopsLogger']) && \is_object($GLOBALS['xoopsLogger'])) {
                $GLOBALS['xoopsLogger']->addExtra('SystemI18n', $e->getMessage());
            }
        }
    }

    /**
     * Phase B — re-negotiate against the authenticated user's stored
     * preference and, when it diverges from Phase A's choice, PERSIST it
     * for the next request without changing the locale of the response
     * already in progress.
     *
     * The response's locale is fixed by Phase A. A response must not mix
     * locales, and PHP constants are single-shot per request (define()
     * cannot be re-run for an already-defined constant) — every
     * constant-tier string resolved before this point (Phase A's
     * language/global, /errors, /pagetype includes, and any legacy load
     * before auth) KEEPS its Phase-A value for the rest of the request. A
     * mid-response swap that reloaded only the array-backed catalogs would
     * therefore produce a single HTTP response containing strings from two
     * locales, which is worse than doing nothing. So when the authenticated
     * user's preference differs from Phase A's result, Phase B only writes
     * the cookie mirror (so Phase A negotiates correctly on the VERY NEXT
     * request) and emits `core.i18n.locale.deferred` for listeners; it never
     * touches self::$context, $xoopsConfig['language'], the active
     * Translation instance, or the Direction cache.
     *
     * Safe GET/HEAD navigation refreshes once after cookie persistence. POST,
     * AJAX, CLI and marked requests remain deferred; clients rejecting cookies
     * cannot loop. Neither path changes the locale of an in-progress response.
     *
     * @param array $args unused
     * @return void
     */
    public static function eventCoreIncludeCommonAuthSuccess($args)
    {
        try {
            if (!self::$active || null === self::$context) {
                return;
            }
            if (self::$explicit) {
                // Explicit ?lang= wins for the whole request. For a logged-in user it
                // also becomes the stored preference; otherwise UserPreferenceResolver
                // would outrank the ?lang= cookie and revert the choice on the next page.
                self::persistUserLanguage(self::$context->legacyFolder);
                $server = RequestContext::fromRequest(true)->server;
                if (!headers_sent() && 'GET' === strtoupper((string) ($server['REQUEST_METHOD'] ?? ''))) {
                    $target = QueryParamResolver::redirectTarget($server, 'lang');
                    if (null !== $target) {
                        header('Location: ' . $target, true, 302);
                        exit;
                    }
                }
                return;
            }

            $xoopsPreload = XoopsPreload::getInstance();

            // Re-run the SAME chain (session is now reachable — hasSession=true)
            // so priority-40 SessionResolver is no longer dead (K-01). Keeps the
            // admin/frontend split identical to Phase A.
            $request = RequestContext::fromRequest(true);
            $enabled = new EnabledLocales(null, new LocaleRegistry($GLOBALS['xoopsDB'] ?? null));
            $negotiator = $request->isAdmin
                ? LocaleNegotiator::adminChain($enabled)
                : LocaleNegotiator::frontendChain($enabled);
            if (!$request->isAdmin && self::usesBrowserLanguage()) {
                self::addBrowserLanguage($negotiator, $enabled);
            }

            self::safeTrigger($xoopsPreload, 'core.i18n.resolvers', [$negotiator]);

            $candidate  = $negotiator->negotiate($request);
            $newContext = $candidate->toContext();

            if ($newContext->legacyFolder === self::$context->legacyFolder) {
                return; // Phase B is a no-op when nothing changes.
            }

            // Do NOT reassign self::$context, write $xoopsConfig['language'],
            // rebuild the Translation instance, or clear the Direction cache
            // here — the response's locale is fixed by Phase A (see the
            // method docblock). Only persist the divergent preference via
            // the cookie mirror so Phase A negotiates correctly on the next
            // request, and tell listeners the change was deferred, not made.

            // Cookie mirror so Phase A agrees on the very next request.
            $cookieWritten = false;
            if (function_exists('xoops_setcookie') && !headers_sent()) {
                $cookieWritten = xoops_setcookie(
                    $request->isAdmin ? 'xoops_admin_lang' : 'xoops_lang',
                    $newContext->legacyFolder,
                    time() + 31536000,
                    '/',
                    defined('XOOPS_COOKIE_DOMAIN') ? XOOPS_COOKIE_DOMAIN : '',
                    null,
                    true,
                    'Lax'
                );
            }

            self::safeTrigger($xoopsPreload, 'core.i18n.locale.deferred', [[
                'from'         => self::$context->tag,
                'to'           => $newContext->tag,
                'legacyFolder' => $newContext->legacyFolder,
                'reason'       => 'single-locale-per-response',
            ]]);

            if ($cookieWritten && !headers_sent()) {
                $server = $request->server;
                $server['HTTP_X_REQUESTED_WITH'] = Request::getString('HTTP_X_REQUESTED_WITH', '', 'SERVER');
                $target = PostAuthRedirect::target($server, Request::hasVar(PostAuthRedirect::MARKER, 'GET'));
                if (null !== $target) {
                    header('Location: ' . $target, true, 302);
                    exit;
                }
            }
        } catch (\Throwable $e) {
            trigger_error('SystemI18nPreload Phase B negotiation failed.', E_USER_WARNING);
            if (isset($GLOBALS['xoopsLogger']) && \is_object($GLOBALS['xoopsLogger'])) {
                $GLOBALS['xoopsLogger']->addExtra('SystemI18n', $e->getMessage());
            }
        }
    }

    /**
     * Whether the site owner lets the browser choose the first language
     * (System > Languages, off by default). Never throws.
     *
     * @return bool
     */
    private static function usesBrowserLanguage(): bool
    {
        try {
            $module = xoops_getHandler('module')->getByDirname('system');
            if (!is_object($module)) {
                return false;
            }
            $config = xoops_getHandler('config')->getConfigsByCat(0, (int) $module->getVar('mid'));

            return 1 === (int) ($config['browser_language'] ?? 0);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Let the browser language decide before the site default does.
     *
     * Its place in the chain is after the user's preference and the cookie, so a choice
     * that was made always wins. The resolver's own "first visit only" check must be off:
     * it also counts a signed-in user without a preferred language as a choice, and would
     * switch that user to the site default at sign-in.
     *
     * @param LocaleNegotiator $negotiator frontend chain
     * @param EnabledLocales   $enabled    languages enabled on this site
     * @return void
     */
    private static function addBrowserLanguage(LocaleNegotiator $negotiator, EnabledLocales $enabled): void
    {
        $negotiator->addResolver(new AcceptLanguageResolver(true, false, $enabled));
    }

    /**
     * Store an explicitly chosen language as the logged-in user's preference.
     * Never throws: a failed write only means the choice is not remembered.
     *
     * @param string $folder legacy language folder of the negotiated locale
     * @return void
     */
    private static function persistUserLanguage(string $folder)
    {
        $user = $GLOBALS['xoopsUser'] ?? null;
        if (!$user instanceof \XoopsUser || '' === $folder
            || $folder === (string) $user->getVar('user_language', 'n')) {
            return;
        }
        try {
            $user->setVar('user_language', $folder);
            /** @var \XoopsMemberHandler $memberHandler */
            $memberHandler = xoops_getHandler('member');
            $memberHandler->insertUser($user, true);
        } catch (\Throwable $e) {
            if (isset($GLOBALS['xoopsLogger']) && \is_object($GLOBALS['xoopsLogger'])) {
                $GLOBALS['xoopsLogger']->addExtra('SystemI18n', $e->getMessage());
            }
        }
    }

    /**
     * The negotiated context, if Phase A has run; read by class/template.php
     * to derive xoops_locale/xoops_text_direction. Null before Phase A runs
     * or when the engine is absent.
     *
     * @return LocaleContext|null
     */
    public static function context(): ?LocaleContext
    {
        return self::$context;
    }

    /**
     * Reset all static state — tests only.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$context  = null;
        self::$source   = '';
        self::$explicit = false;
        self::$active   = false;
    }

    /**
     * Build a Translation instance for $ctx, decorated with the persistent
     * catalog cache when enabled and debug mode is off.
     *
     * @param LocaleContext $ctx
     * @return Translation
     */
    private static function buildTranslation(LocaleContext $ctx): Translation
    {
        $debug = (int) ($GLOBALS['xoopsConfig']['debug_mode'] ?? 0) > 0;
        $translation = TranslationFactory::create($ctx->legacyFolder, $ctx->tag, $debug);

        return (CachedCatalogLoader::isEnabled() && !$debug)
            ? CachedCatalogLoader::decorate($translation, $ctx, $debug)
            : $translation;
    }

    /**
     * Fire a XoopsPreload notification event in its OWN guard: a listener
     * exception must be logged and ignored, never allowed to roll back an
     * already-successful negotiation nor be misreported as a negotiation
     * failure (K-02). Everything that CAN legitimately fail negotiation
     * (building the request context, running the resolver chain, writing
     * $xoopsConfig, building the Translation instance) happens OUTSIDE this
     * method, before any of these events fire.
     *
     * @param XoopsPreload $preload
     * @param string       $event
     * @param array        $eventArgs
     * @return void
     */
    private static function safeTrigger(XoopsPreload $preload, string $event, array $eventArgs): void
    {
        try {
            $preload->triggerEvent($event, $eventArgs);
        } catch (\Throwable $e) {
            if (isset($GLOBALS['xoopsLogger']) && \is_object($GLOBALS['xoopsLogger'])) {
                $GLOBALS['xoopsLogger']->addExtra('SystemI18n', 'listener failed on ' . $event . ': ' . $e->getMessage());
            }
        }
    }
}
