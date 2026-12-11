<?php

namespace KanboardTests\units\Notification;

use Kanboard\Model\CommentModel;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectNotificationEventModel;
use Kanboard\Model\TaskModel;
use Kanboard\Notification\WebNotification;
use KanboardTests\units\Base;

class WebNotificationEventFilterTest extends Base
{
    public function testWebNotificationFollowsProjectEventSwitch()
    {
        $projectModel = new ProjectModel($this->container);
        $eventModel = new ProjectNotificationEventModel($this->container);
        $unreadModel = $this->container['userUnreadNotificationModel'];

        $this->assertEquals(1, $projectModel->create(array('name' => 'Comments only')));
        $this->assertTrue($eventModel->saveEventSwitches(1, array(ProjectNotificationEventModel::EVENT_COMMENTS)));

        $notifier = new WebNotification($this->container);
        $notifier->notifyUser(array('id' => 1), CommentModel::EVENT_CREATE, array(
            'task' => array('id' => 1, 'title' => 'Comment task', 'project_id' => 1),
            'comment' => array('id' => 1, 'task_id' => 1, 'comment' => 'Hello', 'visibility' => 'app-user'),
        ));
        $notifier->notifyUser(array('id' => 1), TaskModel::EVENT_CREATE, array(
            'task' => array('id' => 2, 'project_id' => 1),
        ));

        $this->assertSame(1, $unreadModel->countByUser(1));
        $notifications = $unreadModel->getAll(1);
        $this->assertSame(CommentModel::EVENT_CREATE, $notifications[0]['event_name']);
    }

    public function testBatchOverdueNotificationsAreSplitByProjectSwitch()
    {
        $projectModel = new ProjectModel($this->container);
        $eventModel = new ProjectNotificationEventModel($this->container);
        $unreadModel = $this->container['userUnreadNotificationModel'];

        $this->assertEquals(1, $projectModel->create(array('name' => 'Enabled project')));
        $this->assertEquals(2, $projectModel->create(array('name' => 'Disabled project')));
        $this->assertTrue($eventModel->saveEventSwitches(1, array(ProjectNotificationEventModel::EVENT_TASK_OVERDUE)));
        $this->assertTrue($eventModel->saveEventSwitches(2, array()));

        $tasks = array();
        for ($i = 1; $i <= 3; $i++) {
            $tasks[] = array('id' => $i, 'title' => 'Enabled task ' . $i, 'project_id' => 1, 'project_name' => 'Enabled project');
        }
        for ($i = 4; $i <= 5; $i++) {
            $tasks[] = array('id' => $i, 'title' => 'Disabled task ' . $i, 'project_id' => 2, 'project_name' => 'Disabled project');
        }

        $notifier = new WebNotification($this->container);
        $notifier->notifyUser(array('id' => 1), TaskModel::EVENT_OVERDUE, array('tasks' => $tasks));

        $notifications = $unreadModel->getAll(1);
        $this->assertCount(1, $notifications);
        $this->assertSame(TaskModel::EVENT_OVERDUE, $notifications[0]['event_name']);
        $this->assertCount(3, $notifications[0]['event_data']['tasks']);
        $this->assertSame(1, $notifications[0]['event_data']['tasks'][0]['project_id']);
    }
}
