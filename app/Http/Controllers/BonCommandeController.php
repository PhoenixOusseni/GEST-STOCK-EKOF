<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\BonCommande;
use App\Models\BonCommandeDetail;
use App\Models\Client;
use App\Models\Depot;
use App\Models\Stock;
use App\Support\DepotActif;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BonCommandeController extends Controller
{
    public function index(Request $request)
    {
        $query = DepotActif::bonsCommandes()->with(['client'])->withSum('details as quantite_totale', 'quantite');

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }
        if ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }
        if ($request->filled('date_debut') && $request->filled('date_fin')) {
            $query->whereBetween('date_commande', [$request->date_debut, $request->date_fin]);
        }
        if ($request->filled('numero_bon')) {
            $query->where('numero_bon', 'like', '%' . $request->numero_bon . '%');
        }

        $bons = $query->orderByDesc('id')->paginate(15)->withQueryString();
        $clients = Client::orderBy('raison_sociale')->get();
        $stats = [
            'total' => DepotActif::bonsCommandes()->count(),
            'en_cours' => DepotActif::bonsCommandes()->where('statut', 'en_cours')->count(),
            'valides' => DepotActif::bonsCommandes()->where('statut', 'valide')->count(),
        ];

        return view('pages.bons-commandes.index', compact('bons', 'clients', 'stats'));
    }

    public function create()
    {
        $clients = Client::orderBy('raison_sociale')->get();
        $articles = Article::orderBy('designation')->get();
        $depots = Depot::orderBy('designation')->get();

        return view('pages.bons-commandes.create', compact('clients', 'articles', 'depots'));
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);

        DB::beginTransaction();
        try {
            $this->verifierStockDepot($data['articles'], $data['depot_id']);
            $this->diminuerStock($data['articles'], $data['depot_id']);

            $bon = BonCommande::create([
                'date_commande' => $data['date_commande'],
                'client_id' => $data['client_id'] ?? null,
                'type_vente' => 'detail',
                'statut' => 'valide',
                'stock_diminue' => true,
            ]);

            $montantTotal = $this->enregistrerLignes($bon, $data['articles'], $data['depot_id']);
            $bon->update([
                'montant_total' => $montantTotal,
                'montant_paye' => 0,
                'reste_a_payer' => $montantTotal,
            ]);

            DB::commit();

            return redirect()->route('gestions_bons_commandes.show', $bon->id)
                ->with('success', 'Bon de commande enregistré. Le stock du magazin a été diminué.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    public function show(string $id)
    {
        $bon = $this->trouver($id);

        return view('pages.bons-commandes.show', compact('bon'));
    }

    public function edit(string $id)
    {
        $bon = $this->trouver($id);

        $clients = Client::orderBy('raison_sociale')->get();
        $articles = Article::orderBy('designation')->get();
        $depots = Depot::orderBy('designation')->get();

        return view('pages.bons-commandes.edit', compact('bon', 'clients', 'articles', 'depots'));
    }

    public function update(Request $request, string $id)
    {
        $bon = $this->trouver($id);

        $data = $this->valider($request);

        DB::beginTransaction();
        try {
            $suitLeStock = (bool) $bon->stock_diminue;
            if ($suitLeStock) {
                $this->restituerStock($bon);
            }
            $retireMaintenant = $suitLeStock || ! $this->memesQuantites($bon, $this->demandes($data['articles']), (int) $data['depot_id']);
            if ($retireMaintenant) {
                $this->verifierStockDepot($data['articles'], $data['depot_id']);
                $this->diminuerStock($data['articles'], $data['depot_id']);
                $suitLeStock = true;
            }

            $bon->update([
                'date_commande' => $data['date_commande'],
                'client_id' => $data['client_id'] ?? null,
                'statut' => 'valide',
                'stock_diminue' => $suitLeStock,
            ]);
            $bon->details()->delete();
            $montantTotal = $this->enregistrerLignes($bon, $data['articles'], $data['depot_id']);
            $bon->update([
                'montant_total' => $montantTotal,
                'montant_paye' => 0,
                'reste_a_payer' => $montantTotal,
            ]);

            DB::commit();

            return redirect()->route('gestions_bons_commandes.show', $bon->id)
                ->with('success', 'Bon de commande mis à jour.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withInput()->with('error', 'Erreur : ' . $e->getMessage());
        }
    }

    public function destroy(string $id)
    {
        $bon = $this->trouver($id);

        DB::beginTransaction();
        try {
            $bon->load('details');
            if ($bon->stock_diminue) {
                $this->restituerStock($bon);
            }
            $bon->delete();
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->with('error', 'Erreur : ' . $e->getMessage());
        }

        return redirect()->route('gestions_bons_commandes.index')
            ->with('success', 'Bon de commande supprimé. Le stock du magazin a été rétabli.');
    }

    public function transformer(Request $request, string $id)
    {
        return back()->with('error', 'Le bon de commande ne se transforme plus en facture.');
    }

    public function print(string $id)
    {
        $bon = $this->trouver($id);

        return view('pages.bons-commandes.print', compact('bon'));
    }

    private function trouver(string $id): BonCommande
    {
        $bon = DepotActif::bonsCommandes()
            ->with(['client', 'details.article', 'details.depot', 'vente'])
            ->findOrFail($id);

        return $bon;
    }

    private function valider(Request $request): array
    {
        return $request->validate([
            'date_commande' => 'required|date',
            'client_id' => 'nullable|exists:clients,id',
            'depot_id' => 'required|exists:depots,id',
            'articles' => 'required|array|min:1',
            'articles.*.article_id' => 'required|exists:articles,id',
            'articles.*.quantite' => 'required|numeric|min:0.01',
        ]);
    }

    private function enregistrerLignes(BonCommande $bon, array $articles, $depotId): float
    {
        foreach ($articles as $article) {
            BonCommandeDetail::create([
                'bon_commande_id' => $bon->id,
                'article_id' => $article['article_id'],
                'depot_id' => $depotId,
                'quantite' => $article['quantite'],
                'prix_vente' => 0,
                'prix_total' => 0,
            ]);
        }

        return 0;
    }

    private function memesQuantites(BonCommande $bon, array $nouvelles, int $depotId): bool
    {
        $anciennes = [];
        foreach ($bon->details as $detail) {
            if ((int) $detail->depot_id !== $depotId) {
                return false;
            }
            $id = (int) $detail->article_id;
            $anciennes[$id] = ($anciennes[$id] ?? 0) + (float) $detail->quantite;
        }
        ksort($anciennes);
        ksort($nouvelles);
        if (array_keys($anciennes) !== array_map('intval', array_keys($nouvelles))) {
            return false;
        }
        foreach ($anciennes as $id => $qte) {
            if (abs($qte - (float) ($nouvelles[$id] ?? 0)) > 0.0001) {
                return false;
            }
        }

        return true;
    }

    private function demandes(array $articles): array
    {
        $demandes = [];
        foreach ($articles as $article) {
            $articleId = (int) ($article['article_id'] ?? 0);
            if (! $articleId) {
                continue;
            }
            $demandes[$articleId] = ($demandes[$articleId] ?? 0) + (float) $article['quantite'];
        }

        return $demandes;
    }

    private function verifierStockDepot(array $articles, $depotId): void
    {
        $depot = Depot::find($depotId);
        foreach ($this->demandes($articles) as $articleId => $quantite) {
            $stock = Stock::where('article_id', $articleId)->where('depot_id', $depotId)->lockForUpdate()->first();
            $disponible = $stock ? (float) $stock->quantite_disponible : 0;
            if ($disponible < $quantite) {
                $nom = Article::find($articleId)->designation ?? 'article';
                $lieu = $depot->designation ?? 'magazin';
                throw new \Exception("L'article {$nom} n'a pas assez de stock dans {$lieu}. Disponible : {$disponible}, demandé : {$quantite}.");
            }
        }
    }

    private function diminuerStock(array $articles, $depotId): void
    {
        foreach ($this->demandes($articles) as $articleId => $quantite) {
            $stock = Stock::where('article_id', $articleId)->where('depot_id', $depotId)->lockForUpdate()->first();
            $stock->decrement('quantite_disponible', $quantite);
        }
    }

    private function restituerStock(BonCommande $bon): void
    {
        foreach ($bon->details as $detail) {
            $stock = Stock::where('article_id', $detail->article_id)
                ->where('depot_id', $detail->depot_id)
                ->lockForUpdate()
                ->first();
            if ($stock) {
                $stock->increment('quantite_disponible', $detail->quantite);
            }
        }
    }
}
