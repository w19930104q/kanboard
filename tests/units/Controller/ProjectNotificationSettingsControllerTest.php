<?php

namespace KanboardTests\units\Controller;

use Kanboard\Controller\ProjectViewController;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectNotificationEventModel;
use KanboardTests\units\Base;

class ProjectNotificationSettingsControllerTest extends Base
{
    public function testNotificationsPageRendersEventSwitches()
    {
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));
        $projectModel = new ProjectModel($this->container);
        $this->assertEquals(1, $projectModel->create(array('name' => 'Notification settings')));

        $this->container['request'] = new Request(
            $this->container,
            array('REQUEST_METHOD' => 'GET', 'PHP_SELF' => '/index.php'),
            array('project_id' => 1),
            array(),
            array(),
            array()
        );

        $rendered = null;
        $response = $this->getMockBuilder(Response::class)
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('html'))
            ->getMock();
        $response->expects($this->once())
            ->method('html')
            ->willReturnCallback(function ($html) use (&$rendered) {
                $rendered = $html;
            });
        $this->container['response'] = $response;

        (new ProjectViewController($this->container))->notifications();

        $this->assertNotNull($rendered);
        $this->assertStringContainsString('In-site notification events:', $rendered);
        $this->assertStringContainsString('name="notification_events[comment]"', $rendered);
        $this->assertStringContainsString('name="notification_events[task.create]"', $rendered);
        $this->assertStringContainsString('checked="checked"', $rendered);
    }

    public function testUpdateNotificationsSavesProjectEventMatrix()
    {
        $projectModel = new ProjectModel($this->container);
        $eventModel = new ProjectNotificationEventModel($this->container);
        $this->assertEquals(1, $projectModel->create(array('name' => 'Save event switches')));

        $post = array(
            'csrf_token' => $this->container['token']->getCSRFToken(),
            'notification_events' => array(
                ProjectNotificationEventModel::EVENT_COMMENTS => ProjectNotificationEventModel::EVENT_COMMENTS,
                ProjectNotificationEventModel::EVENT_TASK_CREATION => ProjectNotificationEventModel::EVENT_TASK_CREATION,
            ),
        );

        $this->container['request'] = new Request(
            $this->container,
            array('REQUEST_METHOD' => 'POST', 'PHP_SELF' => '/index.php'),
            array('project_id' => 1),
            $post,
            array(),
            array()
        );

        $response = $this->getMockBuilder(Response::class)
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('redirect'))
            ->getMock();
        $response->expects($this->once())
            ->method('redirect')
            ->with($this->callback(function ($url) {
                return strpos($url, 'project_id=1') !== false;
            }));
        $this->container['response'] = $response;

        (new ProjectViewController($this->container))->updateNotifications();

        $this->assertTrue($eventModel->isEnabled(1, 'comment.create'));
        $this->assertTrue($eventModel->isEnabled(1, 'task.create'));
        $this->assertFalse($eventModel->isEnabled(1, 'task.overdue'));
        $this->assertFalse($eventModel->isEnabled(1, 'subtask.create'));
    }
}
