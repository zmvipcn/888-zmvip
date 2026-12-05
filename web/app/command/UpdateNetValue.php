<?php

namespace app\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;
use app\service\NetValueService;

class UpdateNetValue extends Command
{
    protected function configure()
    {
        $this->setName('netvalue:update')
            ->setDescription('Update net value records for all users');
    }

    protected function execute(Input $input, Output $output)
    {
        $currentTime = date('H:i:s');
        $cutoffTime = '15:30:00';
        
        if ($currentTime < $cutoffTime) {
            $output->writeln('Current time is before 15:30, skipping update.');
            return;
        }
        
        $currentDate = date('Y-m-d');
        $dayOfWeek = date('N', strtotime($currentDate));
        
        if ($dayOfWeek >= 6) {
            $output->writeln('Today is weekend, skipping update.');
            return;
        }
        
        $users = Db::table('users')->select()->toArray();
        
        $updatedCount = 0;
        foreach ($users as $user) {
            $result = NetValueService::updateToday($user['id']);
            if ($result) {
                $updatedCount++;
                $output->writeln("Updated net value for user ID: {$user['id']}");
            }
        }
        
        $output->writeln("Net value update completed. Updated {$updatedCount} users.");
    }
}
