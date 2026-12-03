<?php

namespace App\Support;

use App\Models\Setting;

final class LearningSettings
{
    public const KnowledgeBaseEnabled = 'learning.knowledge_base_enabled';

    public const TutorialsEnabled = 'learning.tutorials_enabled';

    public const AutoIntroduceTutorials = 'learning.auto_introduce_tutorials';

    /**
     * Determine whether the knowledge base is enabled globally.
     */
    public static function knowledgeBaseEnabled(): bool
    {
        return Setting::boolean(self::KnowledgeBaseEnabled, true);
    }

    /**
     * Determine whether guided tutorials are enabled globally.
     */
    public static function tutorialsEnabled(): bool
    {
        return Setting::boolean(self::TutorialsEnabled, true);
    }

    /**
     * Determine whether first-time tutorials may open automatically.
     */
    public static function autoIntroduceTutorials(): bool
    {
        return Setting::boolean(self::AutoIntroduceTutorials, true);
    }

    /**
     * Update the learning settings.
     */
    public static function update(bool $knowledgeBaseEnabled, bool $tutorialsEnabled, bool $autoIntroduceTutorials): void
    {
        Setting::set(self::KnowledgeBaseEnabled, $knowledgeBaseEnabled, 'boolean', 'learning');
        Setting::set(self::TutorialsEnabled, $tutorialsEnabled, 'boolean', 'learning');
        Setting::set(self::AutoIntroduceTutorials, $autoIntroduceTutorials, 'boolean', 'learning');
    }
}
