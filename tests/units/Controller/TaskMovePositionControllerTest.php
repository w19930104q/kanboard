<?php

namespace KanboardTests\units\Controller;

use Kanboard\Controller\TaskMovePositionController;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ColumnMoveRestrictionModel;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectRoleModel;
use Kanboard\Model\ProjectUserRoleModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Model\UserModel;
use KanboardTests\units\Base;

class TaskMovePositionControllerTest extends Base
{
    public function testSameColumnPositionSaveBypassesCrossColumnRestriction()
    {
        $this->createRestrictedProject();
        $this->buildJsonRequest(array(
            'column_id' => 1,
            'swimlane_id' => 1,
            'position' => 2,
        ), 'redirect');

        (new TaskMovePositionController($this->container))->save();

        $task = $this->container['taskFinderModel']->getById(1);
        $otherTask = $this->container['taskFinderModel']->getById(2);

        $this->assertEquals(1, $task['column_id']);
        $this->assertEquals(2, $task['position']);
        $this->assertEquals(1, $otherTask['position']);
    }

    public function testCrossColumnSaveStillEnforcesRestriction()
    {
        $this->createRestrictedProject();
        $this->buildJsonRequest(array(
            'column_id' => 2,
            'swimlane_id' => 1,
            'position' => 1,
        ));

        $this->expectException(AccessForbiddenException::class);
        (new TaskMovePositionController($this->container))->save();
    }

    private function createRestrictedProject()
    {
        $userModel = new UserModel($this->container);
        $projectModel = new ProjectModel($this->container);
        $projectRoleModel = new ProjectRoleModel($this->container);
        $projectUserRoleModel = new ProjectUserRoleModel($this->container);
        $columnMoveRestrictionModel = new ColumnMoveRestrictionModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);

        $this->assertEquals(2, $userModel->create(array('username' => 'member')));
        $this->assertEquals(1, $projectModel->create(array('name' => 'Project A')));
        $this->assertEquals(1, $projectRoleModel->create(1, 'Restricted Role'));
        $this->assertEquals(1, $columnMoveRestrictionModel->create(1, 1, 1, 2, true));
        $this->assertTrue($projectUserRoleModel->addUser(1, 2, 'Restricted Role'));

        $this->assertEquals(1, $taskCreationModel->create(array(
            'project_id' => 1,
            'title' => 'Task 1',
            'column_id' => 1,
        )));
        $this->assertEquals(2, $taskCreationModel->create(array(
            'project_id' => 1,
            'title' => 'Task 2',
            'column_id' => 1,
        )));

        $_SESSION['user'] = array(
            'id' => 2,
            'role' => Role::APP_USER,
            'username' => 'member',
        );
    }

    private function buildJsonRequest(array $values, $responseMethod = null)
    {
        $this->container['request'] = $this->getMockBuilder(Request::class)
            ->setConstructorArgs(array(
                $this->container,
                array(
                    'REQUEST_METHOD' => 'POST',
                    'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
                    'CONTENT_TYPE' => 'application/json',
                ),
                array(
                    'task_id' => 1,
                    'project_id' => 1,
                    'csrf_token' => $this->container['token']->getReusableCSRFToken(),
                ),
            ))
            ->onlyMethods(array('getBody'))
            ->getMock();

        $this->container['request']
            ->expects($this->atLeastOnce())
            ->method('getBody')
            ->willReturn(json_encode($values));

        $this->container['response'] = $this->getMockBuilder(Response::class)
            ->setConstructorArgs(array($this->container))
            ->onlyMethods(array('redirect'))
            ->getMock();

        $this->container['response']
            ->expects($responseMethod === 'redirect' ? $this->once() : $this->never())
            ->method('redirect');
    }
}
