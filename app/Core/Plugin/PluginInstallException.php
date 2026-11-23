<?php

/**
 * A plugin package that cannot be installed or updated.
 *
 * @package LumoraFiction
 * @subpackage Plugin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Plugin;

use RuntimeException;

/**
 * The message is always a plain sentence written for the administrator, with no paths and no library wording, so the
 * screen can show it as it is.
 */
final class PluginInstallException extends RuntimeException
{
}
