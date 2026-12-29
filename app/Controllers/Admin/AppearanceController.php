<?php

/**
 * Appearance: the installed themes, choosing the active one, installing, updating and deleting themes, and the active theme's options.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Controllers\Admin;

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\AdminView;
use LumoraFiction\Core\Http\BasePath;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Package\PackageReadme;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Core\Update\ReleaseNotes;
use LumoraFiction\Core\Theme\ThemeArchive;
use LumoraFiction\Core\Theme\ThemeInstallException;
use LumoraFiction\Core\Theme\ThemeRenderer;
use LumoraFiction\Core\Theme\ThemeScreenshot;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\FooterText;
use LumoraFiction\Services\ThemeManager;
use LumoraFiction\Services\ThemeChoice;
use LumoraFiction\Services\ThemeOptions;
use LumoraFiction\Services\ThemeSettings;

final class AppearanceController extends AdminController
{
    private const THEMES_PATH = 'appearance';

    private const OPTIONS_PATH = 'appearance/options';

    private const STALE_FORM = 'Your session expired, so nothing was changed. Please try again.';

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly ThemeRenderer $themes,
        private readonly ThemeSettings $settings,
        private readonly ThemeOptions $options,
        private readonly ThemeManager $manager,
        private readonly ThemeScreenshot $screenshots,
        private readonly ThemeChoice $choice,
        private readonly FooterText $footerText,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function themes(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $active = $this->themes->activeTheme();
        $catalog = $this->themes->catalog();
        $cards = [];
        $readmes = new PackageReadme();

        foreach ([...array_values($catalog->installed()), $catalog->fallback()] as $theme) {
            $cards[] = [
                'theme' => $theme,
                'active' => $theme->slug === $active->slug,
                'screenshot' => $this->screenshots->locate($theme) === null
                    ? ''
                    : AdminUrl::to(self::THEMES_PATH . '/screenshot/' . $theme->slug) . '?v=' . rawurlencode($theme->version),
                'problems' => $this->manager->problemsFor($theme),
                // The panel sits under the details section's <h3>.
                'readme' => $theme->builtIn ? null : $readmes->read($theme->path, 4),
                'selectable' => !$theme->builtIn && !$this->manager->isInUse($theme->slug),
                // A link to the public site that starts a preview. Not offered for the theme already in use, or one that cannot run here.
                'previewUrl' => !$theme->builtIn && $theme->slug !== $active->slug && $this->choice->previewable($theme->slug) ? BasePath::get() . '/?theme=' . rawurlencode($theme->slug) : '',
            ];
        }

        return $this->view->render('appearance-themes', [
            'cards' => $cards,
            'chosenMissing' => !$this->settings->chosenIsAvailable() ? $this->settings->chosenSlug() : '',
            'previewing' => $this->choice->storedPreview(),
            'visitorChoice' => ['enabled' => $this->choice->enabled(), 'ticked' => $this->choice->ticked()],
            'visitorToken' => Csrf::token('admin_appearance_visitor'),
            'visitorAction' => AdminUrl::to(self::THEMES_PATH . '/visitor-choice'),
            'activateToken' => Csrf::token('admin_appearance_activate'),
            'installToken' => Csrf::token('admin_appearance_install'),
            'updateToken' => Csrf::token('admin_appearance_update'),
            'bulkToken' => Csrf::token('admin_appearance_bulk'),
            'activateAction' => AdminUrl::to(self::THEMES_PATH . '/activate'),
            'installAction' => AdminUrl::to(self::THEMES_PATH . '/install'),
            'updateAction' => AdminUrl::to(self::THEMES_PATH . '/update'),
            'checkAction' => AdminUrl::to(self::THEMES_PATH . '/check-updates'),
            'githubUpdateAction' => AdminUrl::to(self::THEMES_PATH . '/update-from-github'),
            'themeUpdates' => $this->manager->availableUpdates(),
            'bulkAction' => AdminUrl::to(self::THEMES_PATH . '/bulk'),
            'optionsUrl' => AdminUrl::to(self::OPTIONS_PATH),
            'uploadsAllowed' => $this->manager->uploadsAllowed(),
            'canWrite' => $this->manager->canWrite(),
            'maxUploadMegabytes' => intdiv(ThemeArchive::MAX_ARCHIVE_BYTES, 1048576),
        ], $user, 'Themes', self::THEMES_PATH, $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string> $params
     */
    public function activate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $slug = (string) $request->input('theme');
        $theme = $this->themes->catalog()->find($slug);

        if (!$this->validToken($request, 'admin_appearance_activate')) {
            $this->flash->add('error', self::STALE_FORM);
        } elseif ($theme !== null && $this->manager->problemsFor($theme) !== []) {
            $this->flash->add('error', '"' . $theme->name . '" cannot be used on this site. ' . implode(' ', $this->manager->problemsFor($theme)));
        } elseif ($this->settings->activate($slug, $user, $request->ip())) {
            // Showing a theme as a preview is pointless once it is the site's own.
            if ($this->choice->storedPreview() === $slug) {
                $this->choice->clearPreview();
            }

            $this->flash->add('success', 'The theme was changed.');
        } else {
            $this->flash->add('error', 'That theme is not available.');
        }

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function saveVisitorChoice(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, 'admin_appearance_visitor')) {
            $this->flash->add('error', self::STALE_FORM);
        } elseif ($this->choice->save($request->checked('visitor_choice'), $request->inputList('visitor_themes'), $user, $request->ip())) {
            $this->flash->add('success', 'The theme choice for visitors was saved.');
        } else {
            $this->flash->add('success', 'Nothing needed changing.');
        }

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * Makes the theme being previewed the site's theme, which also ends the preview.
     *
     * @param array<string, string> $params
     */
    public function activatePreview(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, ThemeChoice::PREVIEW_TOKEN)) {
            $this->flash->add('error', self::STALE_FORM);

            return $this->backToPreview($request);
        }

        $theme = $this->choice->activatePreview($this->settings, $user, $request->ip());

        if ($theme === null) {
            $this->flash->add('error', 'That theme is not available, so nothing was changed.');
            $this->choice->clearPreview();

            return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
        }

        $this->flash->add('success', '"' . $theme->name . '" is now the theme of the site.');

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function exitPreview(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if ($this->validToken($request, ThemeChoice::PREVIEW_TOKEN)) {
            $this->choice->clearPreview();
        }

        return $this->backToPreview($request);
    }

    /**
     * Back to the public page the banner was on. The address comes from the form but must be a path on this site.
     */
    private function backToPreview(Request $request): Response
    {
        $return = $request->input('return') ?? '';

        return Response::redirect(preg_match('#^/(?![/\\\\])[^\s"\'<>\\\\]{0,500}\z#', $return) === 1 ? $return : BasePath::get() . '/', 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function install(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if ($this->exceedsServerLimit($request)) {
            $this->flash->add('error', 'That file is larger than this server accepts, so nothing was installed.');
        } elseif (!$this->validToken($request, 'admin_appearance_install')) {
            $this->flash->add('error', self::STALE_FORM);
        } else {
            try {
                $installed = $this->manager->install($request->upload('theme_zip'), $user, $request->ip());

                $this->flash->add('success', '"' . $installed['name'] . '" version ' . $installed['version'] . ' was installed. It is not in use yet; choose "Use this theme" when you are ready.');
            } catch (ThemeInstallException $exception) {
                $this->flash->add('error', $exception->getMessage());
            }
        }

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function update(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if ($this->exceedsServerLimit($request)) {
            $this->flash->add('error', 'That file is larger than this server accepts, so nothing was changed.');
        } elseif (!$this->validToken($request, 'admin_appearance_update')) {
            $this->flash->add('error', self::STALE_FORM);
        } else {
            try {
                $updated = $this->manager->update($request->upload('theme_zip'), (string) $request->input('theme'), $request->checked('allow_older'), $user, $request->ip());

                $this->flash->add('success', $updated['from'] === $updated['to']
                    ? '"' . $updated['name'] . '" was reinstalled at version ' . $updated['to'] . '. Its saved options were kept.'
                    : '"' . $updated['name'] . '" was changed from version ' . $updated['from'] . ' to ' . $updated['to'] . '. Its saved options were kept.');
            } catch (ThemeInstallException $exception) {
                $this->flash->add('error', $exception->getMessage() . ' The theme was left as it was.');
            }
        }

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * Asks GitHub about newer releases of the themes that say where theirs come from. Nothing is installed.
     *
     * @param array<string, string> $params
     */
    public function checkUpdates(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, 'admin_appearance_update')) {
            $this->flash->add('error', self::STALE_FORM);
        } else {
            $result = $this->manager->checkForUpdates();

            foreach ($result['errors'] as $message) {
                $this->flash->add('warning', 'Could not check ' . $message);
            }

            if ($result['checked'] === 0) {
                $this->flash->add('info', 'No installed theme says where its updates come from, so there was nothing to check.');
            } elseif ($result['updates'] !== []) {
                $this->flash->add('success', count($result['updates']) . ' ' . (count($result['updates']) === 1 ? 'update is' : 'updates are') . ' available. Open the theme\'s Details to review it.');
            } elseif ($result['errors'] === []) {
                $this->flash->add('success', 'Every theme that can be checked is up to date.');
            }
        }

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * Updates one theme from its GitHub release. The first post only shows what would change; the download happens after
     * the Administrator confirms.
     *
     * @param array<string, string> $params
     */
    public function updateFromGitHub(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $back = AdminUrl::to(self::THEMES_PATH);
        $slug = (string) $request->input('theme');

        if (!$this->validToken($request, 'admin_appearance_update')) {
            $this->flash->add('error', self::STALE_FORM);

            return Response::redirect($back, 303);
        }

        $available = $this->manager->availableUpdates()[$slug] ?? null;
        $theme = $this->manager->catalog()->find($slug);

        if ($available === null || $theme === null) {
            $this->flash->add('error', 'There is no update waiting for that theme. Check for updates first.');

            return Response::redirect($back, 303);
        }

        if ($request->input('confirmed') !== '1') {
            $notes = (new ReleaseNotes())->toHtml($available['notes'] ?? '');

            return $this->view->render('package-update', [
                'heading' => 'Update ' . $theme->name . '?',
                'name' => $theme->name,
                'installed' => $theme->version,
                'available' => $available['version'] ?? '',
                'notesHtml' => $notes,
                'notesText' => $notes === null ? ($available['notes'] ?? '') : '',
                'releaseUrl' => $available['url'] ?? '',
                'note' => 'The theme\'s files are replaced with the new release, which is downloaded from its GitHub repository and checked like an uploaded ZIP. Your saved options for this theme, and whether it is the theme in use, are kept. Only the files are kept for the swap: to go back you would need a backup.',
                'bundled' => $theme->bundled,
                'csrfToken' => Csrf::token('admin_appearance_update'),
                'action' => AdminUrl::to(self::THEMES_PATH . '/update-from-github'),
                'fields' => ['theme' => $slug],
                'backUrl' => $back,
            ], $user, 'Update theme', self::THEMES_PATH, $this->flash->pull($request->cookies));
        }

        try {
            $done = $this->manager->updateFromGitHub($slug, false, $user, $request->ip());
            $text = '"' . $done['name'] . '" was changed from version ' . $done['from'] . ' to ' . $done['to'] . '. Its saved options were kept.';
            $this->flash->add('success', $done['bundled'] ? $text . ' It comes with Lumora Fiction: updating the whole site keeps this copy only while its version is higher than the one that release ships.' : $text);
        } catch (ThemeInstallException $exception) {
            $this->flash->add('error', $exception->getMessage() . ' The theme was left as it was.');
        }

        return Response::redirect($back, 303);
    }

    /**
     * Deleting asks for confirmation on a page of its own, so the first post only shows that page.
     *
     * @param array<string, string> $params
     */
    public function bulk(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $slugs = $request->inputList('themes');

        if (!$this->validToken($request, 'admin_appearance_bulk')) {
            $this->flash->add('error', self::STALE_FORM);
        } elseif ($request->input('bulk_action') !== 'delete') {
            $this->flash->add('error', 'Choose what to do with the selected themes.');
        } elseif ($slugs === []) {
            $this->flash->add('error', 'Tick at least one theme first.');
        } elseif (!$request->checked('confirmed')) {
            $plan = $this->manager->deletionPlan($slugs);

            if ($plan['deletable'] !== []) {
                return $this->confirmDeletePage($request, $user, $plan);
            }

            $this->flash->add('error', 'None of the selected themes can be deleted. ' . implode(' ', $plan['kept']));
        } else {
            $result = $this->manager->delete($slugs, $user, $request->ip());

            if ($result['deleted'] !== []) {
                $names = array_map(static fn ($theme): string => '"' . $theme->name . '"', $result['deleted']);

                $this->flash->add('success', (count($names) === 1 ? 'The theme ' : 'The themes ') . implode(', ', $names) . (count($names) === 1 ? ' was deleted.' : ' were deleted.'));

                // A preview of a theme that no longer exists would only fall back by itself; say so instead.
                $previewed = $this->choice->storedPreview();

                if ($previewed !== null && in_array($previewed, array_map(static fn ($theme): string => $theme->slug, $result['deleted']), true)) {
                    $this->choice->clearPreview();
                    $this->flash->add('info', 'You were previewing a theme that was just deleted, so the preview has ended.');
                }
            }

            foreach ($result['kept'] as $slug => $reason) {
                $this->flash->add('warning', '"' . mb_substr((string) $slug, 0, 50) . '" was not deleted. ' . $reason);
            }
        }

        return Response::redirect(AdminUrl::to(self::THEMES_PATH), 303);
    }

    /**
     * A theme's preview picture, sent only to an administrator and only after its bytes were checked.
     *
     * @param array<string, string> $params
     */
    public function screenshot(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::THEMES_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $theme = $this->themes->catalog()->find($params['slug'] ?? '');
        $picture = $theme === null ? null : $this->screenshots->locate($theme);
        $bytes = $picture === null ? false : file_get_contents($picture['path']);

        if ($picture === null || $bytes === false) {
            return Response::plain('Not found', 404);
        }

        return new Response($bytes, 200, [
            'Content-Type' => $picture['mime'],
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    /**
     * @param array<string, string> $params
     */
    public function showOptions(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::OPTIONS_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $theme = $this->themes->activeTheme();
        $this->themes->bootTheme($theme);

        return $this->optionsPage($request, $user, $this->options->values($theme->slug), []);
    }

    /**
     * @param array<string, string> $params
     */
    public function saveOptions(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::OPTIONS_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $theme = $this->themes->activeTheme();
        $this->themes->bootTheme($theme);

        // Nothing is stored for a form that fails the token check, so a forged request cannot fill the uploads folder.
        if (!$this->validToken($request, 'admin_appearance_options')) {
            $message = $this->exceedsServerLimit($request)
                ? 'That upload is larger than this server accepts, so nothing was saved. Use a smaller picture.'
                : 'Your session expired, so nothing was saved. Please check the options and save again.';

            return $this->optionsPage($request, $user, $this->options->values($theme->slug), ['form' => $message], 400);
        }

        $input = [];
        $sent = [];

        foreach ($this->options->fields() as $field) {
            $name = 'opt_' . $field['key'];

            if ($field['type'] === 'image') {
                $sent[$field['key']] = ['upload' => $request->upload($name), 'remove' => $request->checked('remove_' . $field['key'])];

                continue;
            }

            $input[$field['key']] = match ($field['type']) {
                'checkbox' => $request->checked($name),
                // A colour input always submits something, so a separate box says "use the theme's own colour".
                'color' => $request->checked('inherit_' . $field['key']) ? '' : (string) $request->input($name),
                default => (string) $request->input($name),
            };
        }

        $pictures = $this->options->receivePictures($theme->slug, $sent);
        $result = $this->options->validate($theme->slug, $input + $pictures['images']);
        $errors = $pictures['errors'] + $result['errors'];

        if ($errors !== []) {
            $this->options->discardPictures($pictures['created']);

            return $this->optionsPage($request, $user, $result['values'], $errors, 422);
        }

        $changed = $this->options->save($theme->slug, $result['values'], $user, $request->ip());

        $this->flash->add('success', $changed === [] ? 'Nothing needed changing.' : 'Theme options saved.');

        return Response::redirect(AdminUrl::to(self::OPTIONS_PATH), 303);
    }

    /**
     * The footer text belongs to the site, so it is saved by a form of its own and is never part of a theme's options.
     *
     * @param array<string, string> $params
     */
    public function saveFooterText(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::OPTIONS_PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $theme = $this->themes->activeTheme();
        $this->themes->bootTheme($theme);
        $text = (string) $request->input('footer_text');

        if (!$this->validToken($request, 'admin_appearance_footer')) {
            return $this->optionsPage($request, $user, $this->options->values($theme->slug), [], 400, $text, 'Your session expired, so nothing was saved. Please check the footer text and save again.');
        }

        $checked = FooterText::validate($text);

        if ($checked['error'] !== '') {
            return $this->optionsPage($request, $user, $this->options->values($theme->slug), [], 422, $text, $checked['error']);
        }

        $this->flash->add('success', $this->footerText->save($text, $user, $request->ip()) ? 'Footer text saved.' : 'Nothing needed changing.');

        return Response::redirect(AdminUrl::to(self::OPTIONS_PATH), 303);
    }

    /**
     * PHP drops the whole form when a file is larger than post_max_size, so the token is missing too; telling that
     * apart from an expired session saves the administrator a confusing message.
     */
    private function exceedsServerLimit(Request $request): bool
    {
        return $request->post === [] && (int) ($request->server['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /**
     * @param array{deletable: list<\LumoraFiction\Core\Theme\ThemeInfo>, kept: array<string, string>} $plan
     */
    private function confirmDeletePage(Request $request, User $user, array $plan): Response
    {
        return $this->view->render('appearance-bulk-delete', [
            'themes' => $plan['deletable'],
            'kept' => $plan['kept'],
            'anyBundled' => array_filter($plan['deletable'], static fn ($theme): bool => $theme->bundled) !== [],
            'csrfToken' => Csrf::token('admin_appearance_bulk'),
            'action' => AdminUrl::to(self::THEMES_PATH . '/bulk'),
            'backUrl' => AdminUrl::to(self::THEMES_PATH),
        ], $user, 'Delete themes', self::THEMES_PATH, $this->flash->pull($request->cookies));
    }

    /**
     * @param array<string, string|bool> $values
     * @param array<string, string> $errors
     */
    private function optionsPage(Request $request, User $user, array $values, array $errors, int $status = 200, ?string $footerText = null, string $footerError = ''): Response
    {
        $theme = $this->themes->activeTheme();

        return $this->view->render('appearance-options', [
            'footerText' => $footerText ?? $this->footerText->current(),
            'footerError' => $footerError,
            'footerMax' => FooterText::MAX_LENGTH,
            'footerToken' => Csrf::token('admin_appearance_footer'),
            'footerAction' => AdminUrl::to(self::OPTIONS_PATH . '/footer-text'),
            'themeName' => $theme->name,
            'fields' => $this->options->displayFields($values),
            'hasUpload' => $this->options->hasImageField(),
            'values' => $values,
            'errors' => $errors,
            'csrfToken' => Csrf::token('admin_appearance_options'),
            'action' => AdminUrl::to(self::OPTIONS_PATH),
        ], $user, 'Theme options', self::OPTIONS_PATH, $this->flash->pull($request->cookies), $status);
    }
}
