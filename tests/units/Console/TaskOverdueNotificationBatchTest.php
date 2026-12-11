<?php

namespace KanboardTests\units\Console;

use Kanboard\Console\TaskOverdueNotificationCommand;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectNotificationEventModel;
use Kanboard\Model\ProjectUserRoleModel;
use Kanboard\Model\TaskFinderModel;
use Kanboard\Model\TaskModel;
use Kanboard\Model\UserModel;
use Kanboard\Model\UserNotificationFilterModel;
use Kanboard\Model\UserUnreadNotificationModel;
use Kanboard\Notification\MailNotification;
use Kanboard\Notification\WebNotification;
use KanboardTests\units\Base;

class TaskOverdueNotificationBatchTest extends Base
{
    public function testBatchOverdueNotificationsReachEveryEligibleProjectMember()
    {
        $projectModel = new ProjectModel($this->container);
        $userModel = new UserModel($this->container);
        $projectUserRoleModel = new ProjectUserRoleModel($this->container);
        $eventModel = new ProjectNotificationEventModel($this->container);
        $unreadModel = new UserUnreadNotificationModel($this->container);
        $notificationTypeModel = $this->container['userNotificationTypeModel'];
        $notificationTypeModel->setType(MailNotification::TYPE, 'Email', MailNotification::class);
        $notificationTypeModel->setType(WebNotification::TYPE, 'Web', WebNotification::class);

        $projectId = $projectModel->create(array('name' => 'Thousand overdue cards'));
        $this->assertSame(1, $projectId);

        $memberOne = $userModel->create(array(
            'username' => 'member-one',
            'email' => 'member-one@example.test',
            'notifications_enabled' => 1,
            'notifications_filter' => UserNotificationFilterModel::FILTER_NONE,
        ));
        $memberTwo = $userModel->create(array(
            'username' => 'member-two',
            'email' => 'member-two@example.test',
            'notifications_enabled' => 1,
            'notifications_filter' => UserNotificationFilterModel::FILTER_NONE,
        ));
        $disabledMember = $userModel->create(array(
            'username' => 'disabled-member',
            'notifications_enabled' => 0,
            'notifications_filter' => UserNotificationFilterModel::FILTER_NONE,
        ));
        $outsider = $userModel->create(array(
            'username' => 'outsider',
            'notifications_enabled' => 1,
            'notifications_filter' => UserNotificationFilterModel::FILTER_NONE,
        ));

        $this->assertGreaterThan(1, $memberOne);
        $this->assertGreaterThan(1, $memberTwo);
        $this->assertTrue($projectUserRoleModel->addUser($projectId, $memberOne, Role::PROJECT_MEMBER));
        $this->assertTrue($projectUserRoleModel->addUser($projectId, $memberTwo, Role::PROJECT_MANAGER));
        $this->assertTrue($projectUserRoleModel->addUser($projectId, $disabledMember, Role::PROJECT_MEMBER));

        $notificationTypeModel->saveSelectedTypes($memberOne, array('web'));
        $notificationTypeModel->saveSelectedTypes($memberTwo, array('web'));
        $eventModel->saveEventSwitches($projectId, array(ProjectNotificationEventModel::EVENT_TASK_OVERDUE));

        $this->insertOverdueTasks($projectId, 1000, array($memberOne, $memberTwo));

        $tasks = (new TaskFinderModel($this->container))->getOverdueTasks();
        $this->assertCount(1000, $tasks);

        $command = new TaskOverdueNotificationCommand($this->container);
        $start = microtime(true);
        $command->sendOverdueTaskNotifications($tasks);
        $elapsed = microtime(true) - $start;

        $notificationsOne = $unreadModel->getAll($memberOne);
        $notificationsTwo = $unreadModel->getAll($memberTwo);

        $this->assertCount(1, $notificationsOne);
        $this->assertCount(1, $notificationsTwo);
        $this->assertSame(TaskModel::EVENT_OVERDUE, $notificationsOne[0]['event_name']);
        $this->assertCount(1000, $notificationsOne[0]['event_data']['tasks']);
        $this->assertCount(1000, $notificationsTwo[0]['event_data']['tasks']);
        $this->assertSame(1, $unreadModel->countByUser($memberOne));
        $this->assertSame(1, $unreadModel->countByUser($memberTwo));
        $this->assertSame(0, $unreadModel->countByUser($disabledMember));
        $this->assertSame(0, $unreadModel->countByUser($outsider));
        $this->assertLessThan(15.0, $elapsed);
    }

    public function testDisabledOverdueSwitchCreatesNoWebNotifications()
    {
        $projectModel = new ProjectModel($this->container);
        $userModel = new UserModel($this->container);
        $projectUserRoleModel = new ProjectUserRoleModel($this->container);
        $eventModel = new ProjectNotificationEventModel($this->container);
        $unreadModel = new UserUnreadNotificationModel($this->container);
        $notificationTypeModel = $this->container['userNotificationTypeModel'];
        $notificationTypeModel->setType(MailNotification::TYPE, 'Email', MailNotification::class);
        $notificationTypeModel->setType(WebNotification::TYPE, 'Web', WebNotification::class);

        $projectId = $projectModel->create(array('name' => 'Overdue disabled'));
        $userId = $userModel->create(array(
            'username' => 'overdue-off-member',
            'notifications_enabled' => 1,
            'notifications_filter' => UserNotificationFilterModel::FILTER_NONE,
        ));

        $projectUserRoleModel->addUser($projectId, $userId, Role::PROJECT_MEMBER);
        $notificationTypeModel->saveSelectedTypes($userId, array('web'));
        $eventModel->saveEventSwitches($projectId, array());
        $this->insertOverdueTasks($projectId, 10, array($userId));

        $tasks = (new TaskFinderModel($this->container))->getOverdueTasks();
        (new TaskOverdueNotificationCommand($this->container))->sendOverdueTaskNotifications($tasks);

        $this->assertSame(0, $unreadModel->countByUser($userId));
    }

    private function insertOverdueTasks($projectId, $count, array $ownerIds)
    {
        $now = time();
        $due = $now - 86400;
        $placeholders = array();
        $params = array();

        for ($i = 1; $i <= $count; $i++) {
            $placeholders[] = '(?, ?, ?, ?, ?, ?, ?)';
            $params[] = 'Overdue card ' . $i;
            $params[] = (int) $projectId;
            $params[] = $due;
            $params[] = 1;
            $params[] = (int) $ownerIds[($i - 1) % count($ownerIds)];
            $params[] = 1;
            $params[] = $now;
        }

        $sql = 'INSERT INTO ' . TaskModel::TABLE
            . ' (title, project_id, date_due, creator_id, owner_id, is_active, date_creation) VALUES '
            . implode(', ', $placeholders);

        $this->container['db']->execute($sql, $params);
    }
}
