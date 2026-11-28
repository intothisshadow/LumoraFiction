<?php

/**
 * The Dummy Content screen under Maintenance: make placeholder content, or remove all of it.
 *
 * @package LumoraFiction
 * @subpackage Plugins
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 0.1.0
 */

declare(strict_types=1);

namespace LumoraFiction\Plugins\DummyContent;

use LumoraFiction\Controllers\Admin\AdminController;
use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\AdminView;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\User;
use LumoraFiction\Services\AuthService;
use RuntimeException;
use Throwable;

final class Screen extends AdminController
{
    public const PATH = 'maintenance/dummy-content';

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly Generator $generator,
        private readonly Tracker $tracker,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        return $this->page($request, $user, Options::defaults(), []);
    }

    /**
     * @param array<string, string> $params
     */
    public function generate(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $input = [];

        foreach ([...array_keys(Options::FIELDS), 'seed'] as $field) {
            $input[$field] = $request->input($field);
        }

        $result = Options::fromInput($input);

        if (!$this->validToken($request, 'dummy_content_generate')) {
            return $this->page($request, $user, $result['values'], ['form' => 'Your session expired, so nothing was made. Please check the numbers and try again.'], 400);
        }

        if ($result['options'] === null) {
            return $this->page($request, $user, $result['values'], $result['errors'], 422);
        }

        try {
            $report = $this->generator->generate($result['options'], $user, $request->ip());
        } catch (RuntimeException $exception) {
            $this->flash->add('error', $exception->getMessage());

            return Response::redirect(AdminUrl::to(self::PATH), 303);
        } catch (Throwable $exception) {
            // The details are already in the error log; the screen only needs to say it failed.
            $this->flash->add('error', 'Making the content failed part way. Some of it may exist; remove it all and try again with smaller numbers. The error log has the details.');

            throw $exception;
        }

        $this->flash->add('success', sprintf(
            'Made %s users, %s terms, %s stories, %s chapters (%s words), %s bookmarks, %s comments (%s of them replies, %s reports, comments switched off on %s places), %s news posts and %s pages, with %s series, %s collections (%s stories in them, %s waiting for approval) and %s kudos (switched off on %s stories), in %s seconds.',
            number_format($report['users']),
            number_format($report['terms']),
            number_format($report['stories']),
            number_format($report['chapters']),
            number_format($report['words']),
            number_format($report['bookmarks']),
            number_format($report['comments'] + $report['replies']),
            number_format($report['replies']),
            number_format($report['reports']),
            number_format($report['closures']),
            number_format($report['news']),
            number_format($report['pages']),
            number_format($report['series']),
            number_format($report['collections']),
            number_format($report['memberships']),
            number_format($report['waiting']),
            number_format($report['kudos']),
            number_format($report['kudos_off']),
            (string) $report['seconds'],
        ));

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * @param array<string, string> $params
     */
    public function remove(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, 'dummy_content_remove')) {
            $this->flash->add('error', 'Your session expired, so nothing was removed. Please try again.');
        } elseif (!$request->checked('confirm')) {
            $this->flash->add('error', 'Tick the box to confirm, so nothing is removed by accident.');
        } else {
            try {
                $removed = $this->generator->removeAll($user, $request->ip());
                $this->flash->add('success', sprintf(
                    'Removed %s users, %s terms, %s stories, %s chapters, %s bookmarks, %s comments, %s reports, %s comments-off settings, %s news posts and %s pages, plus %s series, %s collections and %s kudos.',
                    number_format($removed['user']),
                    number_format($removed['term']),
                    number_format($removed['story']),
                    number_format($removed['chapter']),
                    number_format($removed['bookmark']),
                    number_format($removed['comment']),
                    number_format($removed['report']),
                    number_format($removed['closure']),
                    number_format($removed['news']),
                    number_format($removed['page']),
                    number_format($removed['series']),
                    number_format($removed['collection']),
                    number_format($removed['kudos']),
                ));
            } catch (RuntimeException $exception) {
                $this->flash->add('error', $exception->getMessage());
            }
        }

        return Response::redirect(AdminUrl::to(self::PATH), 303);
    }

    /**
     * @param array<string, int|string> $values
     * @param array<string, string> $errors
     */
    private function page(Request $request, User $user, array $values, array $errors, int $status = 200): Response
    {
        $this->tracker->ensureTable();

        $content = (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();

            try {
                require $__file;
            } catch (Throwable $exception) {
                ob_end_clean();

                throw $exception;
            }

            return (string) ob_get_clean();
        })(dirname(__DIR__) . '/views/screen.php', [
            'values' => $values,
            'errors' => $errors,
            'counts' => $this->tracker->counts() + ['comment' => $this->tracker->commentCount(), 'kudos' => $this->tracker->kudosCount()],
            'generateToken' => Csrf::token('dummy_content_generate'),
            'removeToken' => Csrf::token('dummy_content_remove'),
            'generateAction' => AdminUrl::to(self::PATH . '/generate'),
            'removeAction' => AdminUrl::to(self::PATH . '/remove'),
        ]);

        return $this->view->renderContent($content, $user, 'Dummy content', self::PATH, $this->flash->pull($request->cookies), $status);
    }
}
