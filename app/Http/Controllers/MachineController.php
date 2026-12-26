<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\OfficeController;
use App\Models\Institute;
use App\Services\Acts\Daily;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Attendance machines of ZKTeco that push by themselves (ADMS). They know nothing but fixed addresses and their serial number, so the serial number,
 * which the institute writes in its settings, says whose machine it is. Only a number and a time are read: finger templates that a machine sends are
 * thrown away unread.
 */
class MachineController extends Controller
{
    private static function say(string $text): Response
    {
        return response($text, 200, ['Content-Type' => 'text/plain']);
    }

    private static function find(Request $request): ?Institute
    {
        $sn = (string) $request->query('SN');

        return preg_match('/^[A-Za-z0-9-]{5,40}$/', $sn) ? Institute::where('settings', 'like', '%"'.$sn.'"%')->get()->first(fn (Institute $i): bool => in_array($sn, array_column((array) $i->setting('devices'), 'sn'), true)) : null;
    }

    public function data(Request $request, Daily $daily): Response
    {
        $i = self::find($request);
        if ($i === null) {
            return self::say('OK');
        }
        Cache::put('machine:'.$request->query('SN'), now()->toIso8601String(), 86400 * 30);
        if ($request->isMethod('get')) {
            return self::say(implode("\n", ['GET OPTION FROM: '.$request->query('SN'), 'ATTLOGStamp=None', 'OPERLOGStamp=9999', 'ATTPHOTOStamp=None', 'ErrorDelay=60', 'Delay=30', 'TransTimes=00:00;14:05', 'TransInterval=1', 'TransFlag=TransData AttLog', 'TimeZone=6', 'Realtime=1', 'Encrypt=None']));
        }
        if ($request->query('table') !== 'ATTLOG' || ! $i->isRunning()) {
            return self::say('OK');
        }
        $read = Tenant::for($i, fn (): array => Tenant::change(fn (): array => OfficeController::lines($request->getContent(), $daily)));

        return self::say('OK: '.$read['read']);
    }

    public function ask(Request $request): Response
    {
        return self::say('OK');
    }
}
