<?php

namespace Kanboard\Model;

use Kanboard\Core\Base;

/**
 * Project notification event switches
 *
 * The switches control only in-site (Web) notifications. Other delivery
 * channels keep their own user and project configuration.
 */
class ProjectNotificationEventModel extends Base
{
    /**
     * SQL table name
     *
     * @var string
     */
    const TABLE = 'project_has_notification_events';

    const EVENT_COMMENTS = 'comment';
    const EVENT_TASK_CREATION = 'task.create';
    const EVENT_TASK_CHANGES = 'task.change';
    const EVENT_TASK_OVERDUE = 'task.overdue';
    const EVENT_SUBTASKS = 'subtask';
    const EVENT_TASK_FILES = 'task.file';
    const EVENT_TASK_LINKS = 'task_internal_link';
    const EVENT_MENTIONS = 'mention';

    /**
     * Cached switch rows for the current request
     *
     * @var array
     */
    private $settingsCache = array();

    /**
     * Get the user-facing event groups
     *
     * @return array<string,string>
     */
    public function getEventTypes()
    {
        return array(
            self::EVENT_COMMENTS => t('Comments'),
            self::EVENT_TASK_CREATION => t('Task creation'),
            self::EVENT_TASK_CHANGES => t('Task updates and moves'),
            self::EVENT_TASK_OVERDUE => t('Overdue tasks'),
            self::EVENT_SUBTASKS => t('Subtasks'),
            self::EVENT_TASK_FILES => t('Task attachments'),
            self::EVENT_TASK_LINKS => t('Internal task links'),
            self::EVENT_MENTIONS => t('Mentions'),
        );
    }

    /**
     * Get the enabled event keys used to render the settings form
     *
     * Projects without explicit configuration keep the historical behavior
     * and receive every supported in-site event.
     *
     * @param  integer $projectId
     * @return string[]
     */
    public function getSelectedEvents($projectId)
    {
        $settings = $this->getSettings($projectId);

        if (empty($settings)) {
            return array_keys($this->getEventTypes());
        }

        $selected = array();
        foreach ($settings as $eventKey => $row) {
            if ((int) $row['is_enabled'] === 1) {
                $selected[] = (string) $eventKey;
            }
        }

        return $selected;
    }

    /**
     * Read all switch rows for a project
     *
     * @param  integer $projectId
     * @return array<string,array>
     */
    public function getSettings($projectId)
    {
        $projectId = (int) $projectId;

        if (! array_key_exists($projectId, $this->settingsCache)) {
            $rows = $this->db->table(self::TABLE)
                ->eq('project_id', $projectId)
                ->findAll();

            $settings = array();
            foreach ($rows as $row) {
                $settings[(string) $row['event_key']] = $row;
            }

            $this->settingsCache[$projectId] = $settings;
        }

        return $this->settingsCache[$projectId];
    }

    /**
     * Save the project event switches from a form or an array of selected keys
     *
     * @param  integer $projectId
     * @param  array   $values
     * @return boolean
     */
    public function saveSettings($projectId, array $values)
    {
        $events = $values;

        if (isset($values['notification_events']) && is_array($values['notification_events'])) {
            $events = $values['notification_events'];
        } elseif (isset($values['event_types']) && is_array($values['event_types'])) {
            $events = $values['event_types'];
        }

        $selected = array();
        foreach ($events as $key => $value) {
            if (is_int($key)) {
                $selected[] = (string) $value;
            } elseif ($value !== false && $value !== 0 && $value !== '0' && $value !== '') {
                $selected[] = (string) $key;
            }
        }

        return $this->saveEventSwitches($projectId, $selected);
    }

    /**
     * Persist the complete event matrix for a project
     *
     * Every catalog event is stored so an unchecked group is an explicit
     * disable rather than the legacy "unconfigured means enabled" state.
     *
     * @param  integer $projectId
     * @param  string[] $selectedEvents
     * @return boolean
     */
    public function saveEventSwitches($projectId, array $selectedEvents)
    {
        $projectId = (int) $projectId;
        $selected = array_values(array_unique(array_map('strval', $selectedEvents)));
        $catalog = $this->getEventTypes();
        $now = time();

        $this->db->startTransaction();

        try {
            $this->db->table(self::TABLE)->eq('project_id', $projectId)->remove();

            foreach ($catalog as $eventKey => $label) {
                $this->db->table(self::TABLE)->insert(array(
                    'project_id' => $projectId,
                    'event_key' => $eventKey,
                    'is_enabled' => in_array($eventKey, $selected, true) ? 1 : 0,
                    'date_creation' => $now,
                ));
            }

            // Keep compatibility with callers that store a concrete event name.
            foreach ($selected as $eventKey) {
                if (! isset($catalog[$eventKey])) {
                    $this->db->table(self::TABLE)->insert(array(
                        'project_id' => $projectId,
                        'event_key' => $eventKey,
                        'is_enabled' => 1,
                        'date_creation' => $now,
                    ));
                }
            }

            $this->db->closeTransaction();
        } catch (\Throwable $e) {
            $this->db->cancelTransaction();
            unset($this->settingsCache[$projectId]);
            throw $e;
        }

        unset($this->settingsCache[$projectId]);
        return true;
    }

    /**
     * Replace the selected event keys for a project
     *
     * This follows the same convention as the other notification type models.
     * Rows absent from the selection are disabled once the project has a
     * configuration.
     *
     * @param  integer $projectId
     * @param  string[] $eventKeys
     * @return boolean
     */
    public function saveSelectedEvents($projectId, array $eventKeys)
    {
        $projectId = (int) $projectId;
        $eventKeys = array_values(array_unique(array_map('strval', $eventKeys)));
        $now = time();

        $this->db->startTransaction();

        try {
            $this->db->table(self::TABLE)->eq('project_id', $projectId)->remove();

            foreach ($eventKeys as $eventKey) {
                $this->db->table(self::TABLE)->insert(array(
                    'project_id' => $projectId,
                    'event_key' => $eventKey,
                    'is_enabled' => 1,
                    'date_creation' => $now,
                ));
            }

            $this->db->closeTransaction();
        } catch (\Throwable $e) {
            $this->db->cancelTransaction();
            unset($this->settingsCache[$projectId]);
            throw $e;
        }

        unset($this->settingsCache[$projectId]);
        return true;
    }

    /**
     * Return true when an in-site event is enabled for the project
     *
     * @param  integer $projectId
     * @param  string  $eventName
     * @return boolean
     */
    public function isEnabled($projectId, $eventName)
    {
        $projectId = (int) $projectId;

        if ($projectId <= 0) {
            return true;
        }

        $settings = $this->getSettings($projectId);

        // Existing projects and projects never configured keep the old behavior.
        if (empty($settings)) {
            return true;
        }

        $eventName = (string) $eventName;
        $family = $this->normalizeEventName($eventName);

        foreach ($settings as $eventKey => $row) {
            if ($this->matchesEventKey((string) $eventKey, $eventName, $family)) {
                return (int) ($row['is_enabled'] ?? 1) === 1;
            }
        }

        return false;
    }

    /**
     * Map a concrete event name to a configurable event group
     *
     * @param  string $eventName
     * @return string
     */
    public function normalizeEventName($eventName)
    {
        $eventName = (string) $eventName;

        if ($eventName === TaskModel::EVENT_CREATE) {
            return self::EVENT_TASK_CREATION;
        }

        if ($eventName === TaskModel::EVENT_OVERDUE) {
            return self::EVENT_TASK_OVERDUE;
        }

        if ($eventName === CommentModel::EVENT_USER_MENTION || $eventName === TaskModel::EVENT_USER_MENTION) {
            return self::EVENT_MENTIONS;
        }

        if (strpos($eventName, 'comment.') === 0) {
            return self::EVENT_COMMENTS;
        }

        if (strpos($eventName, 'subtask.') === 0) {
            return self::EVENT_SUBTASKS;
        }

        if (strpos($eventName, 'task.file.') === 0) {
            return self::EVENT_TASK_FILES;
        }

        if (strpos($eventName, 'task_internal_link.') === 0) {
            return self::EVENT_TASK_LINKS;
        }

        return self::EVENT_TASK_CHANGES;
    }

    /**
     * Match a stored switch key against a concrete event and its group
     *
     * @param  string $storedKey
     * @param  string $eventName
     * @param  string $family
     * @return boolean
     */
    private function matchesEventKey($storedKey, $eventName, $family)
    {
        if ($storedKey === $eventName || $storedKey === $family) {
            return true;
        }

        if (substr($storedKey, -2) === '.*' && strpos($eventName, substr($storedKey, 0, -1)) === 0) {
            return true;
        }

        $prefixes = array(
            self::EVENT_COMMENTS => 'comment.',
            self::EVENT_SUBTASKS => 'subtask.',
            self::EVENT_TASK_FILES => 'task.file.',
            self::EVENT_TASK_LINKS => 'task_internal_link.',
        );

        return isset($prefixes[$storedKey]) && strpos($eventName, $prefixes[$storedKey]) === 0;
    }
}
