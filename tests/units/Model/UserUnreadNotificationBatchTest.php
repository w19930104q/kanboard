<?php

namespace KanboardTests\units\Model;

use Kanboard\Model\UserUnreadNotificationModel;
use Kanboard\Model\TaskModel;
use KanboardTests\units\Base;

class UserUnreadNotificationBatchTest extends Base
{
    public function testCreateManyAndCountMatchList()
    {
        $model = new UserUnreadNotificationModel($this->container);
        $rows = array();

        for ($i = 1; $i <= 1000; $i++) {
            $rows[] = array(
                'user_id' => 1,
                'event_name' => TaskModel::EVENT_CREATE,
                'event_data' => array(
                    'task' => array('id' => $i, 'title' => 'Task #' . $i, 'project_id' => 1),
                ),
            );
        }

        $start = microtime(true);
        $this->assertTrue($model->createMany($rows));
        $elapsed = microtime(true) - $start;

        $this->assertSame(1000, $model->countByUser(1));
        $this->assertCount(1000, $model->getAll(1));
        $this->assertLessThan(10.0, $elapsed);
    }

    public function testCreateManyAcceptsEncodedJson()
    {
        $model = new UserUnreadNotificationModel($this->container);

        $this->assertTrue($model->createMany(array(array(
            'user_id' => 1,
            'event_name' => TaskModel::EVENT_CREATE,
            'event_data' => json_encode(array('task' => array('id' => 1, 'title' => 'Task #1', 'project_id' => 1))),
        ))));

        $notifications = $model->getAll(1);
        $this->assertCount(1, $notifications);
        $this->assertSame(1, $notifications[0]['event_data']['task']['id']);
    }
}
