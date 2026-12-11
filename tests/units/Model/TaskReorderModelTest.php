<?php

namespace KanboardTests\units\Model;

use Kanboard\Model\ProjectModel;
use Kanboard\Model\SwimlaneModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Model\TaskFinderModel;
use Kanboard\Model\TaskReorderModel;
use KanboardTests\units\Base;

class TaskReorderModelTest extends Base
{
    public function testReorderByTaskIdPersistsStableColumnOrder()
    {
        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        $taskFinderModel = new TaskFinderModel($this->container);
        $reorderModel = new TaskReorderModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'Project')));

        foreach (range(1, 4) as $i) {
            $this->assertEquals($i, $taskCreationModel->create(array(
                'project_id' => 1,
                'title' => 'Task '.$i,
                'column_id' => 1,
                'swimlane_id' => 1,
            )));
        }

        $this->assertTrue($reorderModel->reorderByTaskId(1, 1, 1, 'desc'));
        $this->assertSame([4, 3, 2, 1], $this->orderedTaskIds(1, 1, 1));

        $this->assertTrue($reorderModel->reorderByTaskId(1, 1, 1, 'asc'));
        $this->assertSame([1, 2, 3, 4], $this->orderedTaskIds(1, 1, 1));

        foreach ([1, 2, 3, 4] as $taskId) {
            $task = $taskFinderModel->getById($taskId);
            $this->assertSame($taskId, (int) $task['position']);
        }
    }

    public function testReorderOnlyAffectsRequestedColumnAndSwimlane()
    {
        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        $reorderModel = new TaskReorderModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'Project')));
        $swimlaneModel = new SwimlaneModel($this->container);
        $this->assertEquals(2, $swimlaneModel->create(1, 'Second swimlane'));
        $this->assertEquals(1, $taskCreationModel->create(array(
            'project_id' => 1,
            'title' => 'Column 1',
            'column_id' => 1,
            'swimlane_id' => 1,
        )));
        $this->assertEquals(2, $taskCreationModel->create(array(
            'project_id' => 1,
            'title' => 'Column 2',
            'column_id' => 2,
            'swimlane_id' => 1,
        )));
        $this->assertEquals(3, $taskCreationModel->create(array(
            'project_id' => 1,
            'title' => 'Other swimlane',
            'column_id' => 1,
            'swimlane_id' => 2,
        )));

        $this->assertTrue($reorderModel->reorderByTaskId(1, 1, 1, 'desc'));

        $this->assertSame([1], $this->orderedTaskIds(1, 1, 1));
        $this->assertSame([2], $this->orderedTaskIds(1, 1, 2));
        $this->assertSame([3], $this->orderedTaskIds(1, 2, 1));
    }

    private function orderedTaskIds($projectId, $swimlaneId, $columnId)
    {
        $rows = $this->container['db']
            ->table('tasks')
            ->columns('id')
            ->eq('project_id', $projectId)
            ->eq('swimlane_id', $swimlaneId)
            ->eq('column_id', $columnId)
            ->asc('position')
            ->asc('id')
            ->findAll();

        return array_map(static fn (array $row): int => (int) $row['id'], $rows);
    }
}
