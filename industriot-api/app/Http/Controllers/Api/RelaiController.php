<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Relai;
use App\Models\JournalRelai;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpMqtt\Client\MqttClient;
use PhpMqtt\Client\ConnectionSettings;

class RelaiController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->query('user_id');
        $user   = $userId ? \App\Models\Utilisateur::find($userId) : null;

        if (!$user || $user->role === 'admin') {
            $relais = Relai::with(['machine', 'actionneur'])->get();

        } elseif ($user->role === 'chef') {
            $machineIds = \App\Models\Affectation::where('utilisateur_id', $user->id)
                                                 ->pluck('machine_id');
            $relais = Relai::with(['machine', 'actionneur'])
                           ->whereIn('machine_id', $machineIds)
                           ->get();
        } else {
            $actionneurIds = DB::table('actionneur_operateur')
                              ->where('operateur_id', $user->id)
                              ->pluck('actionneur_id');
            $relais = Relai::with(['machine', 'actionneur'])
                           ->whereIn('actionneur_id', $actionneurIds)
                           ->get();
        }

        return response()->json($relais);
    }

    public function update(Request $request, $id)
    {
        $relai      = Relai::findOrFail($id);
        $ancienEtat = $relai->etat;
        $relai->etat = $request->etat;
        $relai->save();

        // Journal
        JournalRelai::create([
            'relais_id'      => $relai->id,
            'utilisateur_id' => $request->utilisateur_id ?? null,
            'ancien_etat'    => $ancienEtat,
            'nouvel_etat'    => $request->etat,
            'source'         => 'MANUEL',
        ]);

        // Publier commande MQTT vers HiveMQ Cloud
        $this->publierCommandeMqtt($relai, $request->etat);

        return response()->json($relai);
    }

    private function publierCommandeMqtt(Relai $relai, $etat)
    {
        try {
            $host     = env('MQTT_HOST');
            $port     = (int) env('MQTT_PORT', 8883);
            $username = env('MQTT_USERNAME');
            $password = env('MQTT_PASSWORD');

            $connectionSettings = (new ConnectionSettings)
                ->setUsername($username)
                ->setPassword($password)
                ->setUseTls(true)
                ->setTlsSelfSignedAllowed(true)
                ->setKeepAliveInterval(10)
                ->setConnectTimeout(5);

            $mqtt = new MqttClient(
                $host,
                $port,
                'laravel-relais-' . $relai->id . '-' . uniqid()
            );

            $mqtt->connect($connectionSettings, false);

            // Topic fixe correspondant à ce que l'ESP32 écoute
            $topic = 'usine/machine' . $relai->machine_id . '/commandes';

            $payload = json_encode([
                'action'     => $etat ? 'ON' : 'OFF',
                'relais_id'  => $relai->id,
                'machine_id' => $relai->machine_id,
                'nom'        => $relai->nom,
                'timestamp'  => now()->timestamp,
            ]);

            $mqtt->publish($topic, $payload, 1);
            $mqtt->disconnect();

            Log::info("MQTT publié → $topic : $payload");

        } catch (\Exception $e) {
            Log::warning('MQTT publish failed: ' . $e->getMessage());
        }
    }
}