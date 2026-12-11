<?php

namespace KanboardTests\units\Controller;

use Kanboard\Controller\WebNotificationController;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Model\TaskFinderModel;
use Kanboard\Model\TaskModel;
use KanboardTests\units\Base;

class NotificationBadgeConsistencyTest extends Base
{
    public function testHeaderCountMatchesListAndClickingNotificationClearsIt()
    {
        $this->container['userSession']->initialize($this->container['userModel']->getById(1));

        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        $taskFinderModel = new TaskFinderModel($this->container);
        $notificationModel = $this->container['userUnreadNotificationModel'];

        $this->assertEquals(1, $projectModel->create(array('name' => 'Badge consistency')));
        $this->assertEquals(1, $taskCreationModel->create(array('title' => 'Badge task', 'project_id' => 1)));
        $task = $taskFinderModel->getDetails(1);

        for ($i = 0; $i < 3; $i++) {
            $notificationModel->create(1, TaskModel::EVENT_CREATE, array('task' => $task));
        }

        $this->container['request'] = new Request(
            $this->container,
            array('REQUEST_METHOD' => 'GET', 'PHP_SELF' => '/index.php'),
            array('user_id' => 1),
            array(),
            array(),
            array()
        );

        $header = $this->container['template']->render('header/user_notifications');
        $this->assertStringContainsString('data-unread-count="3"', $header);
        $this->assertStringContainsString('>3</span>', $header);

        $renderedList = null;
        $response = $this->getMockBuilder(Response::class)
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('html'))
            ->getMock();
        $response->expects($this->once())
            ->method('html')
            ->willReturnCallback(function ($html) use (&$renderedList) {
                $renderedList = $html;
            });
        $this->container['response'] = $response;

        (new WebNotificationController($this->container))->show();

        $this->assertNotNull($renderedList);
        $this->assertStringContainsString('data-notification-count="3"', $renderedList);
        $this->assertStringContainsString('3 notifications', $renderedList);
        $this->assertSame(3, $notificationModel->countByUser(1));
        $this->assertCount(3, $notificationModel->getAll(1));

        $this->container['request'] = new Request(
            $this->container,
            array('REQUEST_METHOD' => 'GET', 'PHP_SELF' => '/index.php'),
            array('notification_id' => 1, 'user_id' => 1),
            array(),
            array(),
            array()
        );

        $redirectResponse = $this->getMockBuilder(Response::class)
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('redirect'))
            ->getMock();
        $redirectResponse->expects($this->once())
            ->method('redirect')
            ->with($this->callback(function ($url) {
                return strpos($url, 'task_id=1') !== false;
            }));
        $this->container['response'] = $redirectResponse;

        (new WebNotificationController($this->container))->redirect();

        $this->assertSame(2, $notificationModel->countByUser(1));
        $headerAfterClick = $this->container['template']->render('header/user_notifications');
        $this->assertStringContainsString('data-unread-count="2"', $headerAfterClick);
        $this->assertStringContainsString('>2</span>', $headerAfterClick);

        $this->assertTrue($notificationModel->markAllAsRead(1));
        $headerEmpty = $this->container['template']->render('header/user_notifications');
        $this->assertStringNotContainsString('data-unread-count', $headerEmpty);
        $this->assertStringNotContainsString('notification-unread-count', $headerEmpty);
    }
}
