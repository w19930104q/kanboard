<?php

namespace Kanboard\Model;

use Kanboard\Core\Base;

/**
 * User Unread Notification
 *
 * @package  Kanboard\Model
 * @author   Frederic Guillot
 */
class UserUnreadNotificationModel extends Base
{
    /**
     * SQL table name
     *
     * @var string
     */
    const TABLE = 'user_has_unread_notifications';

    /**
     * Add unread notification to someone
     *
     * @access public
     * @param  integer   $user_id
     * @param  string    $event_name
     * @param  array     $event_data
     */
    public function create($user_id, $event_name, array $event_data)
    {
        $this->db->table(self::TABLE)->insert(array(
            'user_id' => $user_id,
            'date_creation' => time(),
            'event_name' => $event_name,
            'event_data' => json_encode($event_data),
        ));
    }

    /**
     * Add many unread notifications in chunked multi-row inserts
     *
     * Each row must contain user_id, event_name and event_data. The event
     * data may be an array or an already encoded JSON string.
     *
     * @access public
     * @param  array   $notifications
     * @param  integer $chunkSize
     * @return boolean
     */
    public function createMany(array $notifications, $chunkSize = 200)
    {
        if (empty($notifications)) {
            return true;
        }

        $chunkSize = max(1, (int) $chunkSize);
        $this->db->startTransaction();

        try {
            foreach (array_chunk($notifications, $chunkSize) as $chunk) {
                $placeholders = array();
                $params = array();

                foreach ($chunk as $notification) {
                    $placeholders[] = '(?, ?, ?, ?)';
                    $params[] = (int) $notification['user_id'];
                    $params[] = (int) ($notification['date_creation'] ?? time());
                    $params[] = (string) $notification['event_name'];
                    $params[] = is_string($notification['event_data'])
                        ? $notification['event_data']
                        : json_encode($notification['event_data'], JSON_UNESCAPED_UNICODE);
                }

                $sql = 'INSERT INTO ' . self::TABLE
                    . ' (user_id, date_creation, event_name, event_data) VALUES '
                    . implode(', ', $placeholders);

                $this->db->execute($sql, $params);
            }

            $this->db->closeTransaction();
        } catch (\Throwable $e) {
            $this->db->cancelTransaction();
            throw $e;
        }

        return true;
    }

    /**
     * Get one notification for a user
     *
     * @param  integer $notification_id
     * @param  integer $user_id
     * @return array|null
     */
    public function getByIdAndUser($notification_id, $user_id)
    {
        $notification = $this->db->table(self::TABLE)
            ->eq('id', $notification_id)
            ->eq('user_id', $user_id)
            ->findOne();

        if (! empty($notification)) {
            $this->unserialize($notification);
        }

        return $notification;
    }

    /**
     * Get all notifications for a user
     *
     * @access public
     * @param  integer $user_id
     * @return array
     */
    public function getAll($user_id)
    {
        $events = $this->db->table(self::TABLE)->eq('user_id', $user_id)->asc('date_creation')->findAll();

        foreach ($events as &$event) {
            $this->unserialize($event);
        }

        return $events;
    }

    /**
     * Mark a notification as read
     *
     * @access public
     * @param  integer $user_id
     * @param  integer $notification_id
     * @return boolean
     */
    public function markAsRead($user_id, $notification_id)
    {
        return $this->db->table(self::TABLE)->eq('id', $notification_id)->eq('user_id', $user_id)->remove();
    }

    /**
     * Mark all notifications as read for a user
     *
     * @access public
     * @param  integer $user_id
     * @return boolean
     */
    public function markAllAsRead($user_id)
    {
        return $this->db->table(self::TABLE)->eq('user_id', $user_id)->remove();
    }

    /**
     * Return true if the user as unread notifications
     *
     * @access public
     * @param  integer $user_id
     * @return boolean
     */
    public function hasNotifications($user_id)
    {
        return $this->db->table(self::TABLE)->eq('user_id', $user_id)->exists();
    }

    /**
     * Count unread notifications for a user
     *
     * This is the same table and filter used by getAll(), so the header badge
     * and the notification list cannot drift apart.
     *
     * @access public
     * @param  integer $user_id
     * @return integer
     */
    public function countByUser($user_id)
    {
        return $this->db->table(self::TABLE)->eq('user_id', $user_id)->count();
    }

    /**
     * Alias for countByUser()
     *
     * @access public
     * @param  integer $user_id
     * @return integer
     */
    public function getUnreadCount($user_id)
    {
        return $this->countByUser($user_id);
    }

    /**
     * Alias for countByUser()
     *
     * @access public
     * @param  integer $user_id
     * @return integer
     */
    public function getUnreadNotificationCount($user_id)
    {
        return $this->countByUser($user_id);
    }

    private function unserialize(&$event)
    {
        $event['event_data'] = json_decode($event['event_data'], true);
        $event['title'] = $this->notificationModel->getTitleWithoutAuthor($event['event_name'], $event['event_data']);
    }
}
