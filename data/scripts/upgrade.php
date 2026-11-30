<?php declare(strict_types=1);

namespace Comment;

use Common\Stdlib\PsrMessage;

/**
 * @var Module $this
 * @var \Laminas\ServiceManager\ServiceLocatorInterface $services
 * @var string $newVersion
 * @var string $oldVersion
 *
 * @var \Omeka\Api\Manager $api
 * @var \Laminas\Log\Logger $logger
 * @var \Omeka\Settings\Settings $settings
 * @var \Omeka\Settings\SiteSettings $siteSettings
 * @var \Doctrine\DBAL\Connection $connection
 * @var \Doctrine\ORM\EntityManager $entityManager
 * @var \Omeka\Mvc\Controller\Plugin\Messenger $messenger
 */
$plugins = $services->get('ControllerPluginManager');
$api = $plugins->get('api');
$logger = $services->get('Omeka\Logger');
$settings = $services->get('Omeka\Settings');
$translate = $plugins->get('translate');
$connection = $services->get('Omeka\Connection');
$messenger = $plugins->get('messenger');
$siteSettings = $services->get('Omeka\Settings\Site');
$entityManager = $services->get('Omeka\EntityManager');

if (!method_exists($this, 'checkModuleActiveVersion') || !$this->checkModuleActiveVersion('Common', '3.4.97')) {
    $message = new \Omeka\Stdlib\Message(
        $translate('The module %1$s should be upgraded to version %2$s or later.'), // @translate
        'Common', '3.4.97'
    );
    $messenger->addError($message);
    throw new \Omeka\Module\Exception\ModuleCannotInstallException((string) $translate('Missing requirement. Unable to upgrade.')); // @translate
}

if (version_compare($oldVersion, '3.1.5', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `comment` CHANGE `user_agent` `user_agent` text NOT NULL;
        SQL;
    $connection->executeStatement($sql);
}

if (version_compare($oldVersion, '3.1.11', '<')) {
    $sql = <<<'SQL'
        DELETE FROM `site_setting`
        WHERE `id` IN ("comment_append_item_set_show", "comment_append_item_show", "comment_append_media_show");
        SQL;
    $connection->executeStatement($sql);
}

if (version_compare($oldVersion, '3.3.1.12', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `comment`
        CHANGE `owner_id` `owner_id` INT DEFAULT NULL,
        CHANGE `resource_id` `resource_id` INT DEFAULT NULL,
        CHANGE `site_id` `site_id` INT DEFAULT NULL,
        CHANGE `parent_id` `parent_id` INT DEFAULT NULL,
        CHANGE `modified` `modified` DATETIME DEFAULT NULL
        ;
        SQL;
    $connection->executeStatement($sql);
}

if (version_compare($oldVersion, '3.4.14', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `comment`
        CHANGE `approved` `approved` TINYINT(1) DEFAULT 0 NOT NULL AFTER `parent_id`,
        CHANGE `flagged` `flagged` TINYINT(1) DEFAULT 0 NOT NULL AFTER `approved`,
        CHANGE `spam` `spam` TINYINT(1) DEFAULT 0 NOT NULL AFTER `flagged`,
        CHANGE `email` `email` VARCHAR(190) NOT NULL AFTER `path`,
        CHANGE `name` `name` VARCHAR(190) NOT NULL AFTER `email`,
        CHANGE `ip` `ip` VARCHAR(45) NOT NULL COLLATE `latin1_bin` AFTER `website`,
        CHANGE `user_agent` `user_agent` VARCHAR(1024) NOT NULL AFTER `ip`
        SQL;
    $connection->executeStatement($sql);

    $sql = <<<'SQL'
        ALTER TABLE `comment`
        ADD `edited` DATETIME NULL AFTER `modified`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already created.
    }

    $sql = <<<'SQL'
        CREATE TABLE `comment_subscription` (
            `id` INT AUTO_INCREMENT NOT NULL,
            `owner_id` INT NOT NULL,
            `resource_id` INT NOT NULL,
            `created` DATETIME NOT NULL,
            INDEX `IDX_3B2FA8AE7E3C61F9` (`owner_id`),
            INDEX `IDX_3B2FA8AE89329D25` (`resource_id`),
            PRIMARY KEY(`id`)
        ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB;
        ALTER TABLE `comment_subscription` ADD CONSTRAINT `FK_3B2FA8AE7E3C61F9` FOREIGN KEY (`owner_id`) REFERENCES `user` (`id`) ON DELETE CASCADE;
        ALTER TABLE `comment_subscription` ADD CONSTRAINT `FK_3B2FA8AE89329D25` FOREIGN KEY (`resource_id`) REFERENCES `resource` (`id`) ON DELETE CASCADE;
        SQL;
    try {
        foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $sql) {
            $connection->executeStatement($sql);
        }
    } catch (\Throwable $e) {
        // Already created.
    }

    $manageModuleAndResources = $this->getManageModuleAndResources();
    $strings = [
        'showComment',
    ];
    $globs = [
        'themes/*/view/common/*',
        'themes/*/view/common/*/*',
        'themes/*/view/omeka/site/*/*',
    ];
    $result = [];
    foreach ($globs as $glob) {
        $res = $manageModuleAndResources->checkStringsInFiles($strings, $glob) ?? [];
        $result = array_merge($result, $res);
    }
    if ($result) {
        $message = new PsrMessage(
            'The templates and view helpers were renamed. You should check your theme. Matching templates: {json}', // @translate
            ['json' => json_encode($result, 448)]
        );
        $logger->warn($message->getMessage(), $message->getContext());
        $messenger->addWarning($message);
    }

    // Do not update twice.
    $label = $settings->get('comment_label');
    $structure = $settings->get('comment_structure');
    if (!$label || !$structure) {
        $label = $settings->get('comment_comments_label');
        $settings->set('comment_label', $label);
        $structure = $settings->get('comment_threaded', true) ? 'threaded' : 'flat';
        $settings->set('comment_structure', $structure);
        $settings->set('comment_closed_on_load', false);
        $settings->set('comment_skip_gravatar', false);
    }
    $settings->delete('comment_comments_label');
    $settings->delete('comment_threaded');
    $settings->delete('comment_list_open');

    // Add new site settings according to old settings.
    $siteIds = $api->search('sites', [], ['returnScalar' => 'id'])->getContent();
    foreach ($siteIds as $siteId) {
        $siteSettings->setTargetId($siteId);
        $siteSettings->set('comment_placement_form', ['after/items']);
        $siteSettings->set('comment_placement_list', ['after/items']);
        $siteSettings->set('comment_label', null);
        $siteSettings->set('comment_structure', null);
        $siteSettings->set('comment_closed_on_load', null);
        $siteSettings->set('comment_max_length', null);
        $siteSettings->set('comment_skip_gravatar', null);
        $siteSettings->set('comment_legal_text', null);
        $v = $siteSettings->get('comment_placement_subscription', []);
        $siteSettings->set('comment_placement_subscription', array_diff($v, ['block/items', 'block/media', 'block/item_sets']));
        $v = $siteSettings->get('comment_placement_form', []);
        $siteSettings->set('comment_placement_form', array_diff($v, ['block/items', 'block/media', 'block/item_sets']));
        $v = $siteSettings->get('comment_placement_list', []);
        $siteSettings->set('comment_placement_list', array_diff($v, ['block/items', 'block/media', 'block/item_sets']));
    }

    $message = new PsrMessage(
        'Resource blocks were added to display the comments and the comment form via the theme config.' // @translate
    );
    $messenger->addSuccess($message);

    $message = new PsrMessage(
        'A resource block allows to subscribe to a resource to be notified when a comment is added.' // @translate
    );
    $messenger->addSuccess($message);

    $message = new PsrMessage(
        'An option allows to skip display of gravatar.' // @translate
    );
    $messenger->addSuccess($message);

    $message = new PsrMessage(
        'It is now possible to edit for the user or an admin to edit a comment.' // @translate
    );
    $messenger->addSuccess($message);
}

if (version_compare($oldVersion, '3.4.15', '<')) {
    // Add history column for tracking comment changes.
    $sql = <<<'SQL'
        ALTER TABLE `comment`
        ADD `history` LONGTEXT DEFAULT NULL COMMENT '(DC2Type:json)' AFTER `modified`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already created.
    }

    // Remove edited column (now redundant with history).
    $sql = <<<'SQL'
        ALTER TABLE `comment`
        DROP COLUMN `edited`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already dropped.
    }

    $message = new PsrMessage(
        'Comment history is now tracked. Edits, flags, and moderation actions are recorded. The "edited" column has been removed.' // @translate
    );
    $messenger->addSuccess($message);
}

if (version_compare($oldVersion, '3.4.16', '<')) {
    // TODO This new index was added in 3.4.15, but a bad version during previous upgrade make it skipped.

    // Remove duplicate subscriptions before adding unique constraint.
    // Keep the oldest subscription (smallest id) for each owner-resource pair.
    $sql = <<<'SQL'
        DELETE cs1 FROM `comment_subscription` cs1
        INNER JOIN `comment_subscription` cs2
        WHERE cs1.owner_id = cs2.owner_id
          AND cs1.resource_id = cs2.resource_id
          AND cs1.id > cs2.id;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Ignore errors.
    }

    // Add unique constraint on owner_id + resource_id.
    // Name follows Doctrine convention: UNIQ_ + table hash + column hashes.
    $sql = <<<'SQL'
        ALTER TABLE `comment_subscription`
        ADD UNIQUE INDEX `UNIQ_3B2FA8AE7E3C61F989329D25` (`owner_id`, `resource_id`);
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already exists.
    }

    $message = new PsrMessage(
        'A unique constraint has been added to prevent duplicate subscriptions.' // @translate
    );
    $messenger->addSuccess($message);

    // Add soft delete column.
    $sql = <<<'SQL'
        ALTER TABLE `comment`
        ADD `deleted` TINYINT(1) DEFAULT 0 NOT NULL AFTER `spam`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already created.
    }

    $message = new PsrMessage(
        'Comments can now be soft-deleted. Deleted comments are hidden from the public but preserved for admin review.' // @translate
    );
    $messenger->addSuccess($message);
}

if (version_compare($oldVersion, '3.4.17', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `comment_subscription`
        ADD `last_viewed` DATETIME DEFAULT NULL AFTER `created`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already created.
    }

    $message = new PsrMessage(
        'New comment notifications are now available for subscribed users.' // @translate
    );
    $messenger->addSuccess($message);
}

if (version_compare($oldVersion, '3.4.19', '<')) {
    $sql = <<<'SQL'
        ALTER TABLE `comment`
        MODIFY `deleted` TINYINT(1) DEFAULT 0 NOT NULL AFTER `approved`;
        SQL;
    try {
        $connection->executeStatement($sql);
    } catch (\Throwable $e) {
        // Already reordered.
    }

    // New anti-spam settings: proof-of-work (on by default for anonymous
    // visitors) and optional mx check. The spam checks now delegate to the
    // SpamGuard module when it is active, with a local fallback otherwise.
    $settings->set('comment_pow_skip', false);
    $settings->set('comment_check_dns_mx', false);
}

if (version_compare($oldVersion, '3.4.20', '<')) {
    // The module is no more displayed via the events in the resource pages
    // when the theme manages the resource page blocks, so check if the blocks
    // of the module are placed in each site where the module was displayed,
    // according to its placement and to the module BlocksDisposition.
    $placementSettings = ['comment_placement_subscription', 'comment_placement_form', 'comment_placement_list'];
    $isBlocksDispositionActive = (bool) $connection->fetchOne('SELECT `is_active` FROM `module` WHERE `id` = "BlocksDisposition"');
    $siteSetting = fn (int $siteId, string $name) => json_decode((string) $connection->fetchOne(
        'SELECT `value` FROM `site_setting` WHERE `site_id` = ? AND `id` = ?',
        [$siteId, $name]
    ), true);
    $moduleConfig = $this->getConfig()['resource_page_block_layouts'] ?? [];
    $blockNames = array_keys(($moduleConfig['invokables'] ?? []) + ($moduleConfig['factories'] ?? []));
    $themeManager = $services->get('Omeka\Site\ThemeManager');
    $listBlocks = function ($blocks) use (&$listBlocks): array {
        if (!is_array($blocks)) {
            return is_string($blocks) ? [$blocks] : [];
        }
        $result = [];
        foreach ($blocks as $value) {
            $result = array_merge($result, $listBlocks($value));
        }
        return $result;
    };
    $sitesWithoutBlocks = [];
    foreach ($connection->executeQuery('SELECT `id`, `slug`, `theme` FROM `site`')->fetchAllAssociative() as $site) {
        $theme = $themeManager->getTheme($site['theme']);
        if (!$theme
            || !method_exists($theme, 'isConfigurableResourcePageBlocks')
            || !$theme->isConfigurableResourcePageBlocks()
        ) {
            continue;
        }
        if ($placementSettings
            && !array_filter(array_map(fn ($name) => $siteSetting((int) $site['id'], $name), $placementSettings))
        ) {
            continue;
        }
        if ($isBlocksDispositionActive
            && !in_array(__NAMESPACE__, (array) $siteSetting((int) $site['id'], 'blocksdisposition_item_show'), true)
        ) {
            continue;
        }
        $themeSettings = $siteSetting((int) $site['id'], 'theme_settings_' . $site['theme']) ?: [];
        $siteBlocks = $themeSettings['resource_page_blocks'] ?? $theme->getConfigSpec()['resource_page_blocks'] ?? [];
        if (!array_intersect($blockNames, $listBlocks($siteBlocks))) {
            $sitesWithoutBlocks[] = $site['slug'];
        }
    }
    if ($sitesWithoutBlocks) {
        $message = new \Common\Stdlib\PsrMessage(
            'The theme of these sites manages the resource page blocks, so the module is no more displayed via the events in the resource pages, but its blocks are not placed: {sites}. Add the blocks of the module in the resource pages of these sites, if needed.', // @translate
            ['sites' => implode(', ', $sitesWithoutBlocks)]
        );
        $messenger->addError($message);
    }

    // Since version 3.4.19, the proof of work was never sent, so the anonymous
    // comments were marked as spam.
    if (version_compare($oldVersion, '3.4.19', '>=')) {
        $ids = $connection->executeQuery(
            'SELECT `id` FROM `comment` WHERE `owner_id` IS NULL AND `spam` = 1 AND `created` >= ? ORDER BY `id`',
            ['2026-10-05']
        )->fetchFirstColumn();
        if ($ids) {
            $message = new PsrMessage(
                'Since version 3.4.19, the anonymous comments were wrongly marked as spam. Check the comments marked as spam since then and approve the valid ones ({count}): {ids}.', // @translate
                ['count' => count($ids), 'ids' => implode(',', $ids)]
            );
            $messenger->addWarning($message);
        }
    }
}
