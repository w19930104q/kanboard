<?php

namespace Kanboard\Notification;

use Kanboard\Core\Base;
use Kanboard\Core\Notification\NotificationInterface;
use Kanboard\Model\TaskModel;

/**
 * Web Notification
 *
 * @package  Kanboard\Notification
 * @author   Frederic Guillot
 */
class WebNotification extends Base implements NotificationInterface
{
    /**
     * Notification type
     *
     * @var string
     */
    const TYPE = 'web';

    /**
     * Send notification to a user
     *
     * @access public
     * @param  array     $user
     * @param  string    $event_name
     * @param  array     $event_data
     */
    public function notifyUser(array $user, $event_name, array $event_data)
    {
        $rows = $this->buildNotificationRows((int) $user['id'], (string) $event_name, $event_data);

        if (! empty($rows)) {
            $this->userUnreadNotificationModel->createMany($rows);
        }
    }

    /**
     * Build the unread rows allowed by the project event switches
     *
     * A batched overdue event can contain tasks from several projects when
     * callers group across projects. Split it by project so every project's
     * switch is evaluated independently.
     *
     * @access private
     * @param  integer $user_id
     * @param  string  $event_name
     * @param  array   $event_data
     * @return array[]
     */
    private function buildNotificationRows($user_id, $event_name, array $event_data)
    {
        if ($event_name === TaskModel::EVENT_OVERDUE && ! empty($event_data['tasks']) && is_array($event_data['tasks'])) {
            return $this->buildOverdueNotificationRows($user_id, $event_name, $event_data);
        }

        $projectId = $this->getProjectId($event_data);

        if ($projectId > 0 && ! $this->projectNotificationEventModel->isEnabled($projectId, $event_name)) {
            return array();
        }

        return array($this->createRow($user_id, $event_name, $event_data));
    }

    /**
     * Split a batch of overdue tasks into project-specific notification rows
     *
     * @access private
     * @param  integer $user_id
     * @param  string  $event_name
     * @param  array   $event_data
     * @return array[]
     */
    private function buildOverdueNotificationRows($user_id, $event_name, array $event_data)
    {
        $groups = array();

        foreach ($event_data['tasks'] as $task) {
            $projectId = is_array($task) ? (int) ($task['project_id'] ?? 0) : 0;

            if ($projectId <= 0) {
                $projectId = $this->getProjectId($event_data);
            }

            $groups[$projectId][] = $task;
        }

        $rows = array();
        foreach ($groups as $projectId => $tasks) {
            if ($projectId > 0 && ! $this->projectNotificationEventModel->isEnabled($projectId, $event_name)) {
                continue;
            }

            $payload = array('tasks' => $tasks);

            if (! empty($event_data['project_name'])) {
                $payload['project_name'] = $event_data['project_name'];
            } elseif (! empty($tasks[0]['project_name'])) {
                $payload['project_name'] = $tasks[0]['project_name'];
            }

            $rows[] = $this->createRow($user_id, $event_name, $payload);
        }

        return $rows;
    }

    /**
     * Extract the project id from a standard event payload
     *
     * @access private
     * @param  array $event_data
     * @return integer
     */
    private function getProjectId(array $event_data)
    {
        if (isset($event_data['task']['project_id'])) {
            return (int) $event_data['task']['project_id'];
        }

        if (isset($event_data['project_id'])) {
            return (int) $event_data['project_id'];
        }

        return 0;
    }

    /**
     * Create one batch-insert row
     *
     * @access private
     * @param  integer $user_id
     * @param  string  $event_name
     * @param  array   $event_data
     * @return array
     */
    private function createRow($user_id, $event_name, array $event_data)
    {
        return array(
            'user_id' => $user_id,
            'date_creation' => time(),
            'event_name' => $event_name,
            'event_data' => $event_data,
        );
    }

    /**
     * Send notification to a project
     *
     * @access public
     * @param  array     $project
     * @param  string    $event_name
     * @param  array     $event_data
     */
    public function notifyProject(array $project, $event_name, array $event_data)
    {
    }
}
