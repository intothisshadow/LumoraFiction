<?php

/**
 * Classification > Import terms: choose a kind and a file, read the preview, then apply it.
 *
 * @package LumoraFiction
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.8.0
 */

declare(strict_types=1);

namespace LumoraFiction\Controllers\Admin;

use LumoraFiction\Core\Admin\AdminUrl;
use LumoraFiction\Core\Admin\AdminView;
use LumoraFiction\Core\Http\FlashMessages;
use LumoraFiction\Core\Http\Request;
use LumoraFiction\Core\Http\Response;
use LumoraFiction\Core\Security\Csrf;
use LumoraFiction\Models\Capability;
use LumoraFiction\Models\TermType;
use LumoraFiction\Models\User;
use LumoraFiction\Services\AuthService;
use LumoraFiction\Services\TaxonomyException;
use LumoraFiction\Services\TaxonomyService;
use LumoraFiction\Services\TermImportFile;

/**
 * The uploaded file is read in memory and never kept. The preview page carries its text so the second step can
 * apply it, and that text is checked from scratch when it comes back.
 */
final class TermImportController extends AdminController
{
    private const PATH = 'taxonomy/import';

    private const TOKEN = 'admin_term_import';

    private const SAMPLES = ['format' => 'term-import-sample.csv', 'tags' => 'starter-tags.csv'];

    public function __construct(
        AuthService $auth,
        AdminView $view,
        FlashMessages $flash,
        private readonly TaxonomyService $taxonomy,
        private readonly string $samplePath,
    ) {
        parent::__construct($auth, $view, $flash);
    }

    /**
     * @param array<string, string> $params
     */
    public function show(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        return $user instanceof Response ? $user : $this->page($request, $user, null, [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function sample(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $file = self::SAMPLES[$params['sample'] ?? ''] ?? null;
        $contents = $file === null ? false : file_get_contents($this->samplePath . '/' . $file);

        return $contents === false
            ? Response::redirect(AdminUrl::to(self::PATH), 303)
            : Response::download($contents, (string) $file, 'text/csv; charset=utf-8');
    }

    /**
     * @param array<string, string> $params
     */
    public function preview(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        if (!$this->validToken($request, self::TOKEN)) {
            return $this->page($request, $user, null, ['form' => 'Your session expired. Please choose the file again.'], 400);
        }

        $upload = $request->upload('terms_file');
        $problem = match (true) {
            $upload === null || !$upload->wasSent() => 'Choose a file to read.',
            $upload->problem() !== '' => $upload->problem(),
            $upload->size > TermImportFile::MAX_BYTES => 'That file is too large. The limit is ' . intdiv(TermImportFile::MAX_BYTES, 1024) . ' KB.',
            default => '',
        };

        if ($problem !== '') {
            return $this->page($request, $user, null, ['terms_file' => $problem], 422);
        }

        $contents = file_get_contents($upload->path);
        $type = $this->chosenType($request);

        if ($type === null) {
            return $this->page($request, $user, null, ['kind' => 'Choose which list the file holds.'], 422);
        }

        try {
            $report = $this->taxonomy->import($user, $type, TermImportFile::read((string) $contents), true);
        } catch (TaxonomyException $exception) {
            return $this->page($request, $user, null, ['terms_file' => $exception->getMessage()], 422);
        }

        return $this->page($request, $user, ['report' => $report, 'type' => $type, 'payload' => (string) $contents], [], 200);
    }

    /**
     * @param array<string, string> $params
     */
    public function apply(array $params, Request $request): Response
    {
        $user = $this->guard($request, Capability::ManageSite, self::PATH);

        if ($user instanceof Response) {
            return $user;
        }

        $type = $this->chosenType($request);

        if (!$this->validToken($request, self::TOKEN) || $type === null) {
            return $this->page($request, $user, null, ['form' => 'Your session expired, so nothing was changed. Please choose the file again.'], 400);
        }

        try {
            $report = $this->taxonomy->import($user, $type, TermImportFile::read((string) $request->input('payload')), false, $request->ip());
        } catch (TaxonomyException $exception) {
            return $this->page($request, $user, null, ['terms_file' => $exception->getMessage()], 422);
        }

        $created = count($report['created']);
        $skipped = count($report['skipped']);
        $this->flash->add('success', 'Imported ' . $created . ($created === 1 ? ' new term' : ' new terms') . ' and ' . $report['aliases'] . ($report['aliases'] === 1 ? ' alias' : ' aliases') . '.' . ($skipped > 0 ? ' ' . $skipped . ($skipped === 1 ? ' entry was' : ' entries were') . ' skipped.' : ''));

        return Response::redirect(AdminUrl::to('taxonomy/' . $type->value), 303);
    }

    private function chosenType(Request $request): ?TermType
    {
        $type = TermType::tryFrom((string) $request->input('kind'));

        return $type !== null && in_array($type, $this->types(), true) ? $type : null;
    }

    /**
     * @return list<TermType>
     */
    private function types(): array
    {
        return array_values(array_filter(TermImportFile::TYPES, $this->taxonomy->isEnabled(...)));
    }

    /**
     * @param array{report: array<string, mixed>, type: TermType, payload: string}|null $import
     * @param array<string, string> $errors
     */
    private function page(Request $request, User $user, ?array $import, array $errors, int $status): Response
    {
        return $this->view->render('term-import', [
            'import' => $import,
            'errors' => $errors,
            'errorSummary' => $this->view->fragment('error-summary', ['errors' => $errors]),
            'labels' => $this->taxonomy->labels(),
            'types' => $this->types(),
            'previewAction' => AdminUrl::to(self::PATH . '/preview'),
            'applyAction' => AdminUrl::to(self::PATH . '/apply'),
            'cancelUrl' => AdminUrl::to(self::PATH),
            'sampleUrl' => AdminUrl::to(self::PATH . '/sample'),
            'maxKilobytes' => intdiv(TermImportFile::MAX_BYTES, 1024),
            'maxRows' => TermImportFile::MAX_ROWS,
            'csrfToken' => Csrf::token(self::TOKEN),
        ], $user, 'Import terms', self::PATH, $this->flash->pull($request->cookies), $status);
    }
}
