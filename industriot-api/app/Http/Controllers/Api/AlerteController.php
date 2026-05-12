<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alerte;
use Illuminate\Http\Request;

class AlerteController extends Controller
{
   public function index(Request $request)
{
    $userId = $request->query('user_id');
    $user   = $userId ? \App\Models\Utilisateur::find($userId) : null;

    if (!$user || $user->role === 'admin') {
        $alertes = \App\Models\Alerte::orderBy('cree_le', 'desc')->get();

    } elseif ($user->role === 'chef') {
        $machineIds = \App\Models\Affectation::where('utilisateur_id', $user->id)
                                             ->pluck('machine_id');
        $alertes = \App\Models\Alerte::whereIn('machine_id', $machineIds)
                                     ->orderBy('cree_le', 'desc')
                                     ->get();
    } else {
        // Opérateur → uniquement capteurs de ses actionneurs affectés
        $actionneurIds = \DB::table('actionneur_operateur')
                           ->where('operateur_id', $user->id)
                           ->pluck('actionneur_id');

        $capteurIds = \DB::table('actionneur_capteur')
                        ->whereIn('actionneur_id', $actionneurIds)
                        ->pluck('capteur_id');

        $alertes = \App\Models\Alerte::whereIn('capteur_id', $capteurIds)
                                     ->orderBy('cree_le', 'desc')
                                     ->get();
    }

    // Enrichir chaque alerte avec le nom de l'actionneur
    $alertes = $alertes->map(function($alerte) {
        $actionneur = null;
        if ($alerte->capteur_id) {
            $actionneur = \DB::table('actionneur_capteur')
                ->join('actionneurs', 'actionneurs.id', '=', 'actionneur_capteur.actionneur_id')
                ->where('actionneur_capteur.capteur_id', $alerte->capteur_id)
                ->select('actionneurs.id', 'actionneurs.nom', 'actionneurs.type')
                ->first();
        }
        $alerte->actionneur = $actionneur;

        // Nom machine
        $machine = \App\Models\Machine::find($alerte->machine_id);
        $alerte->machine_nom = $machine?->nom;

        return $alerte;
    });

    return response()->json($alertes);
}

   public function acquitter(Request $request, $id)
{
    $alerte = Alerte::findOrFail($id);
    $alerte->acquittee     = 1;
    $alerte->acquittee_par = $request->utilisateur_id ?? null;
    $alerte->acquittee_le  = now();
    $alerte->save();
    return response()->json(['message' => 'Alerte acquittée']);
}
public function destroy($id)
{
    \App\Models\Alerte::findOrFail($id)->delete();
    return response()->json(['message' => 'Alerte supprimée']);
}

public function destroySelection(Request $request)
{
    $request->validate(['ids' => 'required|array']);
    \App\Models\Alerte::whereIn('id', $request->ids)->delete();
    return response()->json(['message' => 'Alertes supprimées']);
}
}