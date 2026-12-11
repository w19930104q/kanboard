<?php

namespace KanboardTests\units\Model;

use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectNotificationEventModel;
use Kanboard\Model\SubtaskModel;
use Kanboard\Model\TaskModel;
use Kanboard\Model\CommentModel;
use KanboardTests\units\Base;

class ProjectNotificationEventModelTest extends Base
{
    public function testUnconfiguredProjectUsesLegacyDefaultAllEvents()
    {
        $model = new ProjectNotificationEventModel($this->container);
        $projectModel = new ProjectModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'Unconfigured')));

        $this->assertSame(array_keys($model->getEventTypes()), $model->getSelectedEvents(1));
        $this->assertTrue($model->isEnabled(1, CommentModel::EVENT_CREATE));
        $this->assertTrue($model->isEnabled(1, TaskModel::EVENT_CREATE));
        $this->assertTrue($model->isEnabled(1, TaskModel::EVENT_OVERDUE));
    }

    public function testFormSettingsRestrictEventsPerProject()
    {
        $model = new ProjectNotificationEventModel($this->container);
        $projectModel = new ProjectModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'Comments only')));
        $this->assertEquals(2, $projectModel->create(array('name' => 'Other project')));

        $this->assertTrue($model->saveSettings(1, array(
            'notification_events' => array(
                ProjectNotificationEventModel::EVENT_COMMENTS => ProjectNotificationEventModel::EVENT_COMMENTS,
            ),
        )));

        $this->assertSame(array(ProjectNotificationEventModel::EVENT_COMMENTS), $model->getSelectedEvents(1));
        $this->assertTrue($model->isEnabled(1, CommentModel::EVENT_CREATE));
        $this->assertTrue($model->isEnabled(1, CommentModel::EVENT_UPDATE));
        $this->assertTrue($model->isEnabled(1, CommentModel::EVENT_DELETE));
        $this->assertFalse($model->isEnabled(1, TaskModel::EVENT_CREATE));
        $this->assertFalse($model->isEnabled(1, TaskModel::EVENT_OVERDUE));
        $this->assertFalse($model->isEnabled(1, SubtaskModel::EVENT_CREATE));

        // The other project has no explicit matrix and keeps the legacy default.
        $this->assertTrue($model->isEnabled(2, TaskModel::EVENT_CREATE));
        $this->assertTrue($model->isEnabled(2, CommentModel::EVENT_CREATE));
    }

    public function testConcreteEventKeysAreSupported()
    {
        $model = new ProjectNotificationEventModel($this->container);
        $projectModel = new ProjectModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'Concrete events')));
        $this->assertTrue($model->saveSelectedEvents(1, array(
            CommentModel::EVENT_CREATE,
            TaskModel::EVENT_CREATE,
        )));

        $this->assertTrue($model->isEnabled(1, CommentModel::EVENT_CREATE));
        $this->assertFalse($model->isEnabled(1, CommentModel::EVENT_UPDATE));
        $this->assertTrue($model->isEnabled(1, TaskModel::EVENT_CREATE));
        $this->assertFalse($model->isEnabled(1, TaskModel::EVENT_OVERDUE));
    }

    public function testExplicitEmptySelectionDisablesEveryEvent()
    {
        $model = new ProjectNotificationEventModel($this->container);
        $projectModel = new ProjectModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'All off')));
        $this->assertTrue($model->saveEventSwitches(1, array()));

        $this->assertSame(array(), $model->getSelectedEvents(1));
        $this->assertFalse($model->isEnabled(1, CommentModel::EVENT_CREATE));
        $this->assertFalse($model->isEnabled(1, TaskModel::EVENT_CREATE));
        $this->assertFalse($model->isEnabled(1, TaskModel::EVENT_OVERDUE));
    }
}
