<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Utilisateur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UtilisateurController extends Controller
{
    public function index(Request $request)
{
    $chefId = $request->query('chef_id');
    $role   = $request->query('role');

    $query = \App\Models\Utilisateur::query();

    if ($chefId) {
        $query->where('chef_id', $chefId);
    }
    if ($role) {
        $query->where('role', $role);
    }

    return response()->json($query->get());
}

    public function operateurs()
    {
        return response()->json(Utilisateur::where('role', 'operateur')->get());
    }

    public function store(Request $request)
{
    $request->validate([
        'nom'          => 'required|string|max:100',
        'email'        => ['required', 'email', 'unique:utilisateurs,email', 'regex:/@usine\.local$/'],
        'mot_de_passe' => 'required|string|min:6',
        'role'         => 'required|in:admin,chef,operateur',
        'chef_id'      => 'nullable|integer',
    ]);

    $mots = explode(' ', trim($request->nom));
    $initiales = '';
    foreach ($mots as $mot) {
        $initiales .= strtoupper(mb_substr($mot, 0, 1));
        if (strlen($initiales) >= 3) break;
    }

   $user = Utilisateur::create([
    'nom'          => $request->nom,
    'email'        => $request->email,
    'mot_de_passe' => Hash::make($request->mot_de_passe),
    'role'         => $request->role,
    'initiales'    => $initiales,
    'statut'       => 'ACTIF',
    'mdp_change'   => 0,
    'chef_id'      => $request->role === 'operateur' ? $request->chef_id : null,
]);

    // Si créé par un chef → affecter aux machines du chef
    if ($request->role === 'operateur' && $request->chef_id) {
        $machineIds = \App\Models\Affectation::where('utilisateur_id', $request->chef_id)
                                             ->pluck('machine_id');
        foreach ($machineIds as $machineId) {
            \App\Models\Affectation::firstOrCreate([
                'utilisateur_id' => $user->id,
                'machine_id'     => $machineId,
            ], [
                'affecte_par' => $request->chef_id,
            ]);
        }
    }

    return response()->json($user, 201);
}

    public function update(Request $request, $id)
    {
        $user = Utilisateur::findOrFail($id);

        if ($request->has('email')) {
            if (!preg_match('/@usine\.local$/', $request->email)) {
                return response()->json(['message' => 'L\'email doit être au format @usine.local'], 422);
            }
        }

        $data = $request->except('mot_de_passe');
        if ($request->filled('mot_de_passe')) {
            $data['mot_de_passe'] = Hash::make($request->mot_de_passe);
        }
        $user->update($data);
        return response()->json($user);
    }

    public function destroy($id)
    {
        Utilisateur::findOrFail($id)->delete();
        return response()->json(['message' => 'Utilisateur supprimé']);
    }
}