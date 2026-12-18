<?php

namespace App\Http\Controllers;

use App\Constants\Status;
use App\Events\MessageSend;
use App\Lib\CurlRequest;
use App\Models\CronJob;
use App\Models\CronJobLog;
use App\Models\Sms;
use App\Models\User;
use App\Services\DeviceSmsDispatchService;
use Carbon\Carbon;
use Exception;

class CronController extends Controller
{
    public function cron()
    {
        $general            = gs();
        $general->last_cron = now();
        $general->save();

        $crons = CronJob::with('schedule');

        if (request()->alias) {
            $crons->where('alias', request()->alias);
        } else {
            $crons->where('next_run', '<', now())->where('is_running', Status::YES);
        }
        $crons = $crons->get();
        foreach ($crons as $cron) {
            $cronLog              = new CronJobLog();
            $cronLog->cron_job_id = $cron->id;
            $cronLog->start_at    = now();
            if ($cron->is_default) {
                $controller = new $cron->action[0];
                try {
                    $method = $cron->action[1];
                    $controller->$method();
                } catch (\Exception $e) {
                    $cronLog->error = $e->getMessage();
                }
            } else {
                try {
                    CurlRequest::curlContent($cron->url);
                } catch (\Exception $e) {
                    $cronLog->error = $e->getMessage();
                }
            }
            $cron->last_run = now();
            $cron->next_run = now()->addSeconds((int) $cron->schedule->interval);
            $cron->save();

            $cronLog->end_at = $cron->last_run;

            $startTime         = Carbon::parse($cronLog->start_at);
            $endTime           = Carbon::parse($cronLog->end_at);
            $diffInSeconds     = $startTime->diffInSeconds($endTime);
            $cronLog->duration = $diffInSeconds;
            $cronLog->save();
        }
        if (request()->target == 'all') {
            $notify[] = ['success', 'Cron executed successfully'];
            return back()->withNotify($notify);
        }
        if (request()->alias) {
            $notify[] = ['success', keyToTitle(request()->alias) . ' executed successfully'];
            return back()->withNotify($notify);
        }
    }

    public function sendSMS()
    {
        return $this->sms("send");
    }

    public function resendSMS()
    {
        return $this->sms('reSend');
    }

    // TODO:
    protected function sms($scope)
    {
        try {
            $gs = gs();
            try {
                // V2 jobs are created only when a scheduled message is due;
                // their short lease is therefore never wasted while waiting.
                app(DeviceSmsDispatchService::class)->dispatchDue();
                $smsQuery = Sms::$scope()
                    ->where('sms_type', Status::SMS_TYPE_SEND)
                    ->where('schedule', '<=', now())
                    ->orderBy('schedule', 'ASC')
                    ->with("device")
                    ->whereDoesntHave('device', fn ($query) => $query->whereNotNull('installation_id'))
                    ->take(15);
                $sms = (clone $smsQuery)->get();

                foreach ($sms->groupBy('device_id') as $k => $newSMS) {
                    event(new MessageSend([
                        'success'       => true,
                        "original_data" => [
                            'message' => $newSMS->toArray(),
                        ],
                        'device_id' => @$newSMS->first()->device->device_id
                    ]));
                }
                if ($scope == "send") {
                    $smsQuery->update(['et' => Status::YES]);
                }
                $gs->cron_error_message = null;
            } catch (Exception $ex) {
                $gs->cron_error_message = $ex->getMessage();
            }
            $gs->last_cron = now();
            $gs->save();
        } catch (\Throwable $th) {
            throw new \Exception($th->getMessage());
        }
    }

    public function checkExpiredPlan()
    {
        $users = User::whereNotNull('plan_id')->where('plan_expires_at', '<', Carbon::now())->get();

        foreach ($users as $user) {
            $user->available_sms           = 0;
            $user->available_device_limit  = 0;
            $user->available_group_limit   = 0;
            $user->available_contact_limit = 0;
            $user->daily_sms_limit         = 0;
            $user->plan_campaign_available = 0;
            $user->plan_api_available      = 0;
            $user->plan_scheduled_sms      = 0;
            $user->save();

            notify($user, 'PLAN_EXPIRED', [
                'username' => $user->username
            ]);
        }
    }
}
