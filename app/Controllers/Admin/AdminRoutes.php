<?php

/**
 * Registers the admin area's addresses.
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

use LumoraFiction\Core\Http\Router;

/**
 * Sign-out only answers POST. Any other method gets a 405, so following a link, or a hostile page
 * embedding an image that points here, cannot end someone's session.
 */
final class AdminRoutes
{
    public static function register(
        Router $router,
        AuthController $auth,
        DashboardController $dashboard,
        ArchiveSettingsController $archive,
        EditorSettingsController $editor,
        ContentEditorController $content,
        TermSuggestController $suggest,
        AuthorProfileController $profile,
        TaxonomyController $taxonomy,
        TermImportController $termImport,
        StoryController $stories,
        ChapterController $chapters,
        ReviewController $review,
        UsersController $users,
        AppearanceController $appearance,
        SystemInformationController $systemInformation,
        PluginsController $plugins,
        SpamSettingsController $spam,
        SecurityEventsController $securityEvents,
        SecuritySettingsController $security,
        AlertsController $alerts,
        TrashController $trash,
        NotificationsController $notifications,
        RetentionSettingsController $retention,
        NewsController $news,
        NewsSettingsController $newsSettings,
        FrontPageSettingsController $frontPage,
        DownloadSettingsController $downloadSettings,
        UpdatesController $updates,
        BackupsController $backups,
        MaintenanceModeController $maintenanceMode,
        PageController $pages,
        PrivacySettingsController $privacySettings,
        PrivacyRequestsController $privacyRequests,
        CommentsController $commentsScreen,
        CommentSettingsController $commentSettings,
        SiteLocationController $siteLocation,
        FeedSettingsController $feedSettings,
        SearchSettingsController $searchSettings,
        RedirectsController $redirects,
        SettingsTransferController $settingsTransfer,
        SeriesController $series,
        CollectionController $collections,
        GroupingSettingsController $groupingSettings,
        ImportController $import,
        ImportSettingsController $importSettings,
        ExportController $export,
        CacheSettingsController $cacheSettings,
        MediaController $media,
        AuthorMediaController $authorMedia,
    ): void {
        $router->get('/admin', $dashboard->index(...), 'admin.dashboard');
        $router->get('/admin/login', $auth->showLogin(...), 'admin.login');
        $router->post('/admin/login', $auth->login(...));
        $router->post('/admin/logout', $auth->logout(...), 'admin.logout');
        $router->get('/admin/settings/archive', $archive->show(...), 'admin.settings.archive');
        $router->post('/admin/settings/archive', $archive->update(...));
        $router->post('/admin/settings/archive/reading', $archive->updateReading(...), 'admin.settings.archive.reading');
        $router->post('/admin/settings/archive/time-zone', $archive->updateTimeZone(...), 'admin.settings.archive.time_zone');
        $router->post('/admin/settings/archive/presets',$archive->applyPreset(...), 'admin.settings.archive.presets');
        $router->get('/admin/settings/editor', $editor->show(...), 'admin.settings.editor');
        $router->post('/admin/settings/editor', $editor->update(...));
        $router->get('/admin/settings/security', $security->show(...), 'admin.settings.security');
        $router->post('/admin/settings/security', $security->update(...));
        $router->get('/admin/settings/spam',$spam->show(...), 'admin.settings.spam');
        $router->post('/admin/settings/spam', $spam->update(...));
        $router->post('/admin/settings/spam/resume', $spam->resume(...), 'admin.settings.spam.resume');
        $router->get('/admin/maintenance/security-events', $securityEvents->index(...), 'admin.security-events');
        $router->get('/admin/trash', $trash->index(...), 'admin.trash');
        $router->post('/admin/trash/act', $trash->act(...), 'admin.trash.act');
        $router->get('/admin/notifications', $notifications->index(...), 'admin.notifications');
        $router->post('/admin/notifications/read', $notifications->read(...), 'admin.notifications.read');
        $router->post('/admin/notifications/bulk', $notifications->bulk(...), 'admin.notifications.bulk');
        $router->post('/admin/notifications/read-all', $notifications->readAll(...), 'admin.notifications.read-all');
        $router->get('/admin/settings/retention', $retention->show(...), 'admin.settings.retention');
        $router->post('/admin/settings/retention', $retention->update(...));
        $router->get('/admin/settings/front-page', $frontPage->show(...), 'admin.settings.front-page');
        $router->post('/admin/settings/front-page', $frontPage->update(...));
        $router->get('/admin/settings/downloads', $downloadSettings->show(...), 'admin.settings.downloads');
        $router->post('/admin/settings/downloads', $downloadSettings->update(...));
        $router->get('/admin/settings/cache', $cacheSettings->show(...), 'admin.settings.cache');
        $router->post('/admin/settings/cache', $cacheSettings->update(...));
        $router->get('/admin/settings/feeds', $feedSettings->show(...), 'admin.settings.feeds');
        $router->post('/admin/settings/feeds', $feedSettings->update(...));
        $router->get('/admin/settings/series-collections', $groupingSettings->show(...), 'admin.settings.groupings');
        $router->post('/admin/settings/series-collections', $groupingSettings->update(...));
        $router->get('/admin/settings/import', $importSettings->show(...), 'admin.settings.import');
        $router->post('/admin/settings/import', $importSettings->update(...));
        $router->get('/admin/import', $import->show(...), 'admin.import');
        $router->post('/admin/import', $import->upload(...), 'admin.import.upload');
        $router->get('/admin/import/preview/{token}', $import->preview(...), 'admin.import.preview');
        $router->post('/admin/import/preview/{token}', $import->apply(...), 'admin.import.apply');
        $router->post('/admin/import/preview/{token}/split', $import->resplit(...), 'admin.import.split');
        $router->post('/admin/import/preview/{token}/cancel',$import->cancel(...), 'admin.import.cancel');
        $router->get('/admin/import/run/{token}', $import->progress(...), 'admin.import.run');
        $router->post('/admin/import/run/{token}', $import->step(...), 'admin.import.step');
        $router->post('/admin/import/run/{token}/stop', $import->stop(...), 'admin.import.stop');
        $router->get('/admin/import/report/{token}', $import->report(...), 'admin.import.report');
        $router->get('/admin/import/report/{token}/download', $import->download(...), 'admin.import.download');
        $router->get('/admin/import/report/{token}/undo', $import->showUndo(...), 'admin.import.undo');
        $router->post('/admin/import/report/{token}/undo', $import->undo(...));
        // The fixed word "new" comes before {id} so it is never read as a number.
        $router->get('/admin/export', $export->show(...), 'admin.export');
        // An export is only ever a POST with a token, so it cannot be fetched by a link.
        $router->post('/admin/export/story', $export->story(...), 'admin.export.story');
        $router->post('/admin/export/author', $export->author(...), 'admin.export.author');
        $router->post('/admin/export/archive', $export->archive(...), 'admin.export.archive');
        $router->get('/admin/series', $series->index(...), 'admin.series');
        $router->get('/admin/series/new', $series->showCreate(...), 'admin.series.new');
        $router->post('/admin/series/new', $series->create(...));
        $router->get('/admin/series/{id}', $series->showEdit(...), 'admin.series.edit');
        $router->post('/admin/series/{id}', $series->update(...));
        $router->post('/admin/series/{id}/stories', $series->addStory(...), 'admin.series.add');
        $router->post('/admin/series/{id}/stories/bulk', $series->bulk(...), 'admin.series.bulk');
        $router->post('/admin/series/{id}/stories/{story}/remove', $series->removeStory(...), 'admin.series.remove');
        $router->post('/admin/series/{id}/stories/{story}/move', $series->move(...), 'admin.series.move');
        $router->get('/admin/series/{id}/delete', $series->showDelete(...), 'admin.series.delete');
        $router->post('/admin/series/{id}/delete', $series->delete(...));
        $router->get('/admin/collections', $collections->index(...), 'admin.collections');
        $router->get('/admin/collections/new', $collections->showCreate(...), 'admin.collections.new');
        $router->post('/admin/collections/new', $collections->create(...));
        $router->get('/admin/collections/{id}', $collections->showEdit(...), 'admin.collections.edit');
        $router->post('/admin/collections/{id}', $collections->update(...));
        $router->post('/admin/collections/{id}/submit', $collections->submit(...), 'admin.collections.submit');
        $router->post('/admin/collections/{id}/withdraw', $collections->withdraw(...), 'admin.collections.withdraw');
        $router->post('/admin/collections/{id}/bulk', $collections->bulk(...), 'admin.collections.bulk');
        $router->post('/admin/collections/{id}/approve', $collections->approve(...), 'admin.collections.approve');
        $router->post('/admin/collections/{id}/remove', $collections->remove(...), 'admin.collections.remove');
        $router->get('/admin/collections/{id}/delete', $collections->showDelete(...), 'admin.collections.delete');
        $router->post('/admin/collections/{id}/delete', $collections->delete(...));
        $router->get('/admin/settings/search', $searchSettings->show(...), 'admin.settings.search');
        $router->post('/admin/settings/search', $searchSettings->update(...));
        $router->get('/admin/settings/redirects', $redirects->index(...), 'admin.settings.redirects');
        $router->post('/admin/settings/redirects', $redirects->add(...));
        $router->post('/admin/settings/redirects/bulk', $redirects->bulk(...));
        $router->post('/admin/settings/redirects/{id}/delete', $redirects->delete(...));
        $router->get('/admin/settings/transfer', $settingsTransfer->show(...), 'admin.settings.transfer');
        $router->post('/admin/settings/transfer/export', $settingsTransfer->export(...), 'admin.settings.transfer.export');
        $router->post('/admin/settings/transfer/preview', $settingsTransfer->preview(...), 'admin.settings.transfer.preview');
        $router->post('/admin/settings/transfer/apply', $settingsTransfer->apply(...), 'admin.settings.transfer.apply');
        $router->get('/admin/settings/news',$newsSettings->show(...), 'admin.settings.news');
        $router->post('/admin/settings/news', $newsSettings->update(...));
        // The fixed word "new" comes before {id} so it is never read as a post number.
        $router->get('/admin/news', $news->index(...), 'admin.news');
        $router->post('/admin/news/bulk', $news->bulk(...));
        $router->get('/admin/news/new', $news->showCreate(...), 'admin.news.new');
        $router->post('/admin/news/new', $news->create(...));
        $router->post('/admin/news/images/{id}/delete', $news->deleteImage(...));
        $router->get('/admin/media', $media->index(...), 'admin.media');
        // Before the news picture routes, whose {id} must not be asked about "authors".
        $router->get('/admin/media/authors', $authorMedia->staff(...), 'admin.media.authors');
        $router->post('/admin/media/authors/delete', $authorMedia->staffDelete(...));
        $router->post('/admin/media/authors/allowance', $authorMedia->allowance(...));
        $router->get('/admin/my-pictures', $authorMedia->index(...), 'admin.my-pictures');
        $router->post('/admin/my-pictures/upload', $authorMedia->upload(...));
        $router->post('/admin/my-pictures/delete', $authorMedia->delete(...));
        $router->post('/admin/my-pictures/import', $authorMedia->import(...));
        $router->post('/admin/my-pictures/{id}', $authorMedia->rename(...));
        $router->get('/admin/my-pictures/{id}/delete', $authorMedia->showDelete(...));
        $router->post('/admin/media/upload', $media->upload(...));
        $router->post('/admin/media/delete', $media->delete(...));
        $router->get('/admin/media/{id}', $media->used(...));
        $router->get('/admin/media/{id}/delete', $media->showDelete(...));
        $router->get('/admin/news/{id}', $news->showEdit(...), 'admin.news.edit');
        $router->post('/admin/news/{id}', $news->update(...));
        $router->get('/admin/news/{id}/delete', $news->showDelete(...));
        $router->post('/admin/news/{id}/delete', $news->delete(...));
        $router->post('/admin/news/{id}/publish', $news->publish(...));
        $router->post('/admin/news/{id}/unpublish', $news->unpublish(...));
        $router->get('/admin/news/{id}/preview', $news->preview(...), 'admin.news.preview');
        $router->get('/admin/settings/privacy', $privacySettings->show(...), 'admin.settings.privacy');
        $router->post('/admin/settings/privacy', $privacySettings->update(...));
        $router->post('/admin/settings/privacy/ping-test', $privacySettings->testPing(...), 'admin.settings.privacy.ping-test');
        $router->get('/admin/maintenance/privacy', $privacyRequests->index(...), 'admin.privacy');
        $router->post('/admin/maintenance/privacy/export', $privacyRequests->export(...), 'admin.privacy.export');
        $router->get('/admin/maintenance/privacy/{id}/delete', $privacyRequests->showDelete(...));
        $router->post('/admin/maintenance/privacy/{id}/delete', $privacyRequests->delete(...));
        $router->get('/admin/pages', $pages->index(...), 'admin.pages');
        $router->get('/admin/pages/new', $pages->showCreate(...), 'admin.pages.new');
        $router->post('/admin/pages/new', $pages->create(...));
        $router->post('/admin/pages/starter', $pages->starter(...), 'admin.pages.starter');
        $router->post('/admin/pages/bulk', $pages->bulk(...));
        $router->get('/admin/pages/{id}', $pages->showEdit(...), 'admin.pages.edit');
        $router->post('/admin/pages/{id}', $pages->update(...));
        $router->get('/admin/pages/{id}/delete', $pages->showDelete(...));
        $router->post('/admin/pages/{id}/delete', $pages->delete(...));
        $router->post('/admin/pages/{id}/publish', $pages->publish(...));
        $router->post('/admin/pages/{id}/unpublish', $pages->unpublish(...));
        $router->get('/admin/pages/{id}/preview', $pages->preview(...), 'admin.pages.preview');
        $router->get('/admin/maintenance/alerts', $alerts->index(...), 'admin.alerts');
        $router->post('/admin/maintenance/alerts/email', $alerts->saveEmail(...), 'admin.alerts.email');
        $router->post('/admin/maintenance/alerts/{id}/dismiss', $alerts->dismiss(...), 'admin.alerts.dismiss');
        $router->get('/admin/profile', $profile->show(...), 'admin.profile');
        $router->post('/admin/profile/about', $profile->saveAbout(...), 'admin.profile.about');
        $router->post('/admin/profile/picture', $profile->savePicture(...), 'admin.profile.picture');
        $router->post('/admin/profile/downloads', $profile->saveDownloads(...), 'admin.profile.downloads');
        $router->post('/admin/content/preview',$content->preview(...), 'admin.content.preview');
        $router->post('/admin/content/convert', $content->convert(...), 'admin.content.convert');
        // Before the /admin/taxonomy/{type} pattern below, which would otherwise read "suggest" as a kind.
        $router->get('/admin/taxonomy/suggest', $suggest->suggest(...), 'admin.taxonomy.suggest');
        $router->get('/admin/taxonomy/lookup', $suggest->lookup(...), 'admin.taxonomy.lookup');
        $router->get('/admin/taxonomy', $taxonomy->overview(...), 'admin.taxonomy');
        $router->get('/admin/taxonomy/import', $termImport->show(...), 'admin.taxonomy.import');
        $router->post('/admin/taxonomy/import/preview', $termImport->preview(...), 'admin.taxonomy.import.preview');
        $router->post('/admin/taxonomy/import/apply', $termImport->apply(...), 'admin.taxonomy.import.apply');
        $router->get('/admin/taxonomy/import/sample/{sample}', $termImport->sample(...), 'admin.taxonomy.import.sample');
        $router->post('/admin/taxonomy/required', $taxonomy->saveRequired(...), 'admin.taxonomy.required');
        $router->post('/admin/taxonomy/labels', $taxonomy->saveLabels(...), 'admin.taxonomy.labels');
        $router->get('/admin/taxonomy/term/{id}', $taxonomy->showEdit(...), 'admin.taxonomy.term');
        $router->post('/admin/taxonomy/term/{id}', $taxonomy->update(...));
        $router->post('/admin/taxonomy/term/{id}/aliases', $taxonomy->addAlias(...));
        $router->post('/admin/taxonomy/term/{id}/characters', $taxonomy->addCharacters(...));
        $router->post('/admin/taxonomy/term/{id}/characters/move', $taxonomy->moveCharacterIn(...));
        $router->post('/admin/taxonomy/term/{id}/move', $taxonomy->move(...), 'admin.taxonomy.move');
        $router->post('/admin/stories/{id}/trash', $stories->trash(...), 'admin.stories.trash');
        $router->post('/admin/stories/{id}/duplicate', $stories->duplicate(...), 'admin.stories.duplicate');
        $router->get('/admin/taxonomy/term/{id}/merge', $taxonomy->showMerge(...));
        $router->post('/admin/taxonomy/term/{id}/merge', $taxonomy->merge(...));
        $router->get('/admin/taxonomy/term/{id}/delete', $taxonomy->showDelete(...));
        $router->post('/admin/taxonomy/term/{id}/delete', $taxonomy->delete(...));
        $router->post('/admin/taxonomy/alias/{id}/remove', $taxonomy->removeAlias(...));
        $router->get('/admin/taxonomy/{type}', $taxonomy->list(...), 'admin.taxonomy.list');
        $router->get('/admin/taxonomy/{type}/new', $taxonomy->showCreate(...));
        $router->post('/admin/taxonomy/{type}/new', $taxonomy->create(...));
        $router->post('/admin/taxonomy/{type}/bulk', $taxonomy->bulk(...));
        // The fixed words "all", "new" and "bulk" come before {id} so they are never read as a story number.
        $router->get('/admin/stories', $stories->index(...), 'admin.stories');
        $router->get('/admin/stories/all', $stories->all(...), 'admin.stories.all');
        $router->get('/admin/stories/new', $stories->showCreate(...), 'admin.stories.new');
        $router->post('/admin/stories/new', $stories->create(...));
        $router->post('/admin/stories/bulk', $stories->bulk(...), 'admin.stories.bulk');
        $router->get('/admin/stories/{id}', $stories->showEdit(...), 'admin.stories.edit');
        $router->post('/admin/stories/{id}', $stories->update(...));
        $router->get('/admin/stories/{id}/delete', $stories->showDelete(...));
        $router->post('/admin/stories/{id}/delete', $stories->delete(...));
        $router->post('/admin/stories/{id}/publish', $stories->publish(...));
        $router->post('/admin/stories/{id}/unpublish', $stories->unpublish(...));
        $router->get('/admin/stories/{id}/preview', $stories->preview(...), 'admin.stories.preview');
        $router->get('/admin/stories/{id}/chapters', $chapters->index(...), 'admin.chapters');
        $router->post('/admin/stories/{id}/chapters/move', $chapters->move(...));
        $router->post('/admin/stories/{id}/chapters/bulk', $chapters->bulk(...));
        $router->get('/admin/stories/{id}/chapters/new', $chapters->showCreate(...));
        $router->post('/admin/stories/{id}/chapters/new', $chapters->create(...));
        $router->get('/admin/chapters/{id}', $chapters->showEdit(...), 'admin.chapters.edit');
        $router->post('/admin/chapters/{id}', $chapters->update(...));
        $router->get('/admin/chapters/{id}/delete', $chapters->showDelete(...));
        $router->post('/admin/chapters/{id}/delete', $chapters->delete(...));
        $router->post('/admin/chapters/{id}/trash', $chapters->trash(...), 'admin.chapters.trash');
        $router->get('/admin/chapters/{id}/revisions', $chapters->revisions(...), 'admin.chapters.revisions');
        $router->get('/admin/chapters/{id}/revisions/{revision}', $chapters->revision(...), 'admin.chapters.revision');
        $router->post('/admin/chapters/{id}/revisions/{revision}/restore', $chapters->restoreRevision(...), 'admin.chapters.revision.restore');
        $router->post('/admin/chapters/{id}/publish', $chapters->publish(...));
        $router->post('/admin/chapters/{id}/unpublish', $chapters->unpublish(...));
        $router->get('/admin/chapters/{id}/preview', $chapters->preview(...), 'admin.chapters.preview');
        $router->get('/admin/review', $review->index(...), 'admin.review');
        $router->post('/admin/review/bulk', $review->bulk(...));
        $router->post('/admin/review/{id}/approve', $review->approve(...));
        $router->get('/admin/review/{id}/reject', $review->showReject(...));
        $router->post('/admin/review/{id}/reject', $review->reject(...));
        $router->get('/admin/users', $users->index(...), 'admin.users');
        $router->post('/admin/users/bulk', $users->bulk(...));
        // Before the {id} routes, which would otherwise take "new" for an account.
        $router->get('/admin/users/new', $users->showCreate(...), 'admin.users.new');
        $router->post('/admin/users/new', $users->create(...));
        $router->get('/admin/users/{id}', $users->show(...), 'admin.users.show');
        $router->post('/admin/users/{id}/send-link', $users->sendLink(...));
        $router->post('/admin/users/{id}/role', $users->changeRole(...));
        $router->post('/admin/users/{id}/publishing', $users->setPublishing(...));
        $router->post('/admin/users/{id}/author-clear', $users->clearAuthorInformation(...));
        $router->post('/admin/users/{id}/author-picture-remove', $users->removeAuthorPicture(...));
        $router->get('/admin/users/{id}/suspend', $users->showSuspend(...));
        $router->post('/admin/users/{id}/suspend', $users->suspend(...));
        $router->get('/admin/users/{id}/reinstate', $users->showReinstate(...));
        $router->post('/admin/users/{id}/reinstate', $users->reinstate(...));
        $router->get('/admin/appearance', $appearance->themes(...), 'admin.appearance');
        $router->post('/admin/appearance/activate', $appearance->activate(...), 'admin.appearance.activate');
        $router->post('/admin/appearance/install', $appearance->install(...), 'admin.appearance.install');
        $router->post('/admin/appearance/update', $appearance->update(...), 'admin.appearance.update');
        $router->post('/admin/appearance/check-updates', $appearance->checkUpdates(...), 'admin.appearance.check_updates');
        $router->post('/admin/appearance/update-from-github', $appearance->updateFromGitHub(...), 'admin.appearance.update_github');
        $router->post('/admin/appearance/bulk', $appearance->bulk(...), 'admin.appearance.bulk');
        $router->get('/admin/appearance/screenshot/{slug}', $appearance->screenshot(...), 'admin.appearance.screenshot');
        $router->get('/admin/appearance/options', $appearance->showOptions(...), 'admin.appearance.options');
        $router->post('/admin/appearance/options', $appearance->saveOptions(...));
        $router->post('/admin/appearance/options/footer-text', $appearance->saveFooterText(...), 'admin.appearance.footer_text');
        $router->post('/admin/appearance/visitor-choice', $appearance->saveVisitorChoice(...), 'admin.appearance.visitor_choice');
        $router->post('/admin/appearance/preview/activate', $appearance->activatePreview(...), 'admin.appearance.preview.activate');
        $router->post('/admin/appearance/preview/exit', $appearance->exitPreview(...), 'admin.appearance.preview.exit');
        $router->get('/admin/maintenance/system-information',$systemInformation->show(...), 'admin.system-information');
        $router->get('/admin/maintenance/system-information.json', $systemInformation->download(...), 'admin.system-information.download');
        $router->get('/admin/maintenance/plugins', $plugins->index(...), 'admin.plugins');
        $router->post('/admin/maintenance/plugins/activate', $plugins->activate(...), 'admin.plugins.activate');
        $router->post('/admin/maintenance/plugins/deactivate', $plugins->deactivate(...), 'admin.plugins.deactivate');
        $router->post('/admin/maintenance/plugins/bulk', $plugins->bulk(...), 'admin.plugins.bulk');
        $router->post('/admin/maintenance/plugins/install', $plugins->install(...), 'admin.plugins.install');
        $router->post('/admin/maintenance/plugins/check-updates', $plugins->checkUpdates(...), 'admin.plugins.check_updates');
        $router->post('/admin/maintenance/plugins/update', $plugins->updateFromGitHub(...), 'admin.plugins.update');
        $router->get('/admin/maintenance/updates', $updates->index(...), 'admin.updates');
        $router->post('/admin/maintenance/updates/settings', $updates->saveSettings(...), 'admin.updates.settings');
        $router->post('/admin/maintenance/updates/check', $updates->check(...), 'admin.updates.check');
        $router->post('/admin/maintenance/updates/download', $updates->download(...), 'admin.updates.download');
        $router->post('/admin/maintenance/updates/upload', $updates->upload(...), 'admin.updates.upload');
        $router->get('/admin/maintenance/updates/review', $updates->review(...), 'admin.updates.review');
        $router->post('/admin/maintenance/updates/discard', $updates->discard(...), 'admin.updates.discard');
        $router->post('/admin/maintenance/updates/start', $updates->start(...), 'admin.updates.start');
        $router->get('/admin/maintenance/updates/run', $updates->run(...), 'admin.updates.run');
        $router->post('/admin/maintenance/updates/run/advance', $updates->advance(...), 'admin.updates.advance');
        $router->post('/admin/maintenance/updates/run/cancel', $updates->cancel(...), 'admin.updates.cancel');
        $router->post('/admin/maintenance/updates/maintenance/clear', $updates->clearMaintenance(...), 'admin.updates.maintenance.clear');
        $router->get('/admin/maintenance/backups', $backups->index(...), 'admin.backups');
        $router->post('/admin/maintenance/backups/create', $backups->create(...), 'admin.backups.create');
        $router->get('/admin/maintenance/backups/{id}/download/{part}', $backups->download(...), 'admin.backups.download');
        $router->get('/admin/maintenance/backups/{id}/restore', $backups->showRestore(...));
        $router->post('/admin/maintenance/backups/{id}/restore', $backups->restore(...));
        $router->get('/admin/maintenance/backups/{id}/delete', $backups->showDelete(...));
        $router->post('/admin/maintenance/backups/{id}/delete', $backups->delete(...));
        $router->get('/admin/maintenance/mode', $maintenanceMode->show(...), 'admin.maintenance-mode');
        $router->post('/admin/maintenance/mode', $maintenanceMode->update(...));
        $router->get('/admin/comments', $commentsScreen->index(...), 'admin.comments');
        $router->post('/admin/comments/bulk', $commentsScreen->bulk(...), 'admin.comments.bulk');
        $router->post('/admin/comments/closure', $commentsScreen->closure(...), 'admin.comments.closure');
        $router->post('/admin/comments/account',$commentsScreen->account(...), 'admin.comments.account');
        $router->get('/admin/settings/comments', $commentSettings->show(...), 'admin.settings.comments');
        $router->post('/admin/settings/comments', $commentSettings->update(...));
        $router->get('/admin/maintenance/site-location',$siteLocation->show(...), 'admin.site-location');
        $router->post('/admin/maintenance/site-location', $siteLocation->update(...));
    }
}
