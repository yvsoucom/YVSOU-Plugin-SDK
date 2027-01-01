<?php
/** SPDX-FileCopyrightText: 2027 Hangzhou Domain Zones Technology Co., Ltd. */
/** SPDX-License-Identifier: Apache-2.0 */
declare(strict_types=1);
namespace Yvsou\PluginSdk\Tests;
use PHPUnit\Framework\TestCase;
use Yvsou\PluginSdk\PluginApiKernel;

final class PluginMenuApiTest extends TestCase
{
    private function kernel(array $menu, array $actions = []): PluginApiKernel
    {
        return new PluginApiKernel('moneyplugin',
            static fn(string $token,string $operation,string $resource): array => [
                'plugin'=>'moneyplugin','scopes'=>[$operation],'resource'=>$resource,'subject_id'=>7,
            ], [], [], $menu, $actions);
    }

    private function request(PluginApiKernel $kernel,string $path,array $payload,string $operation,string $resource): array
    {
        return $kernel->handle('POST',$path,['Authorization'=>'Bearer '.str_repeat('x',80)],json_encode($payload,JSON_THROW_ON_ERROR));
    }

    public function test_menu_is_plugin_owned_and_returned_after_delegation_verification(): void
    {
        $menu=[['id'=>'finance','label'=>'Finance','children'=>[
            ['id'=>'accounts','label'=>'Accounts','action'=>'account-summary'],
        ]]];
        $actions=['account-summary'=>static fn(array $args,array $claims): string => '<p>ok</p>'];
        $result=$this->request($this->kernel($menu,$actions),'/api/v1/core/menu/tree',[],'menus.read','menu:tree');
        self::assertSame(200,$result['status']);
        self::assertSame($menu,$result['body']['menu']);
    }

    public function test_menu_rejects_invalid_or_ambiguous_tree(): void
    {
        $result=$this->request($this->kernel([['id'=>'x','label'=>'Invalid','children'=>[]]]),'/api/v1/core/menu/tree',[],'menus.read','menu:tree');
        self::assertSame(500,$result['status']);
    }

    public function test_menu_rejects_action_not_registered_by_plugin(): void
    {
        $menu=[['id'=>'finance','label'=>'Finance','action'=>'unregistered']];
        $result=$this->request($this->kernel($menu),'/api/v1/core/menu/tree',[],'menus.read','menu:tree');
        self::assertSame(500,$result['status']);
    }

    public function test_action_dispatches_only_registered_plugin_action(): void
    {
        $kernel=$this->kernel([],['account-summary'=>static fn(array $args,array $claims): string => '<p>User '.$claims['subject_id'].'</p>']);
        $result=$this->request($kernel,'/api/v1/core/actions/execute',['action'=>'account-summary','arguments'=>[]],'actions.execute','action:account-summary');
        self::assertSame(200,$result['status']);
        self::assertSame('<p>User 7</p>',$result['body']['html']);
    }

    public function test_unregistered_action_is_not_executed(): void
    {
        $result=$this->request($this->kernel([]),'/api/v1/core/actions/execute',['action'=>'arbitrary','arguments'=>[]],'actions.execute','action:arbitrary');
        self::assertSame(404,$result['status']);
    }
}
