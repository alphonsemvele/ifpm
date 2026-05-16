<?php
use function Laravel\Folio\{name, middleware};
use Livewire\Volt\Component;
use App\Models\Cycle;
use App\Models\Departement;
use App\Models\Filiere;
use App\Models\Specialite;
use App\Models\Ue;
use App\Models\Cour;
use App\Models\Examen;
use App\Models\Note;
use App\Models\User;

name('admin.notes.index');
middleware(['auth', 'verified']);

new class extends Component {

    // Filtres en cascade
    public $cycle_id       = null;
    public $departement_id = null;
    public $filiere_id     = null;
    public $specialite_id  = null;
    public $ue_id          = null;
    public $cours_id       = null;
    public array $examen_ids = [];

    // Listes déroulantes
    public $cycles       = [];
    public $departements = [];
    public $filieres     = [];
    public $specialites  = [];
    public $ues          = [];
    public $cours_list   = [];
    public $examens      = [];

    // Données tableau
    public $etudiants = [];
    public array $notes = [];

    // UI
    public bool $filtersOpen = true;

    // Notification
    public bool   $showNotification    = false;
    public string $notificationMessage = '';
    public string $notificationType    = 'success';

    public function mount(): void
    {
        $this->cycles  = Cycle::where('status', 'Success')->get();
        $this->examens = collect();
    }

    // ─── Cascades ──────────────────────────────────────────────────────────────

    public function updatedCycleId($value): void
    {
        // Réinitialisation complète en cascade
        $this->departement_id = null;
        $this->filiere_id     = null;
        $this->specialite_id  = null;
        $this->ue_id          = null;
        $this->cours_id       = null;
        $this->examen_ids     = [];

        $this->departements = $value
            ? Departement::where('cycle_id', $value)->get()
            : [];
        $this->filieres    = [];
        $this->specialites = [];
        $this->ues         = [];
        $this->cours_list  = [];

        $this->examens = $value
            ? Examen::where('cycle_id', $value)->orderBy('titre')->get()
            : collect();

        $this->resetEtudiants();
    }

    public function updatedDepartementId($value): void
    {
        $this->filiere_id    = null;
        $this->specialite_id = null;
        $this->ue_id         = null;
        $this->cours_id      = null;

        $this->filieres    = $value
            ? Filiere::where('departement_id', $value)->where('status', 'Success')->get()
            : [];
        $this->specialites = [];
        $this->ues         = [];
        $this->cours_list  = [];

        $this->resetEtudiants();
    }

    public function updatedFiliereId($value): void
    {
        $this->specialite_id = null;
        $this->ue_id         = null;
        $this->cours_id      = null;

        $this->specialites = $value
            ? Specialite::where('filiere_id', $value)->where('status', 'Success')->get()
            : [];
        $this->ues        = [];
        $this->cours_list = [];

        $this->resetEtudiants();
    }

    public function updatedSpecialiteId($value): void
    {
        $this->ue_id    = null;
        $this->cours_id = null;

        $this->cours_list = [];
        $this->reloadUes();
        $this->resetEtudiants();
        // Ne pas appeler tryLoad ici : cours_id vient d'être remis à null
    }

    public function updatedUeId($value): void
    {
        $this->cours_id = null;

        $this->cours_list = $value
            ? Cour::where('ue_id', $value)->where('status', 'Success')->orderBy('name')->get()
            : [];

        $this->resetEtudiants();
        // Ne pas appeler tryLoad ici : cours_id vient d'être remis à null
    }

    public function updatedCoursId($value): void
    {
        $this->resetEtudiants();
        // ✅ On charge uniquement si toutes les conditions sont réunies
        if ($value && $this->specialite_id && !empty($this->examen_ids)) {
            $this->chargerEtudiantsEtNotes();
        }
    }

    // ─── Toggle examen (chips) ─────────────────────────────────────────────────

    public function toggleExamen($id): void
    {
        $id = (int) $id;

        if (in_array($id, $this->examen_ids)) {
            $this->examen_ids = array_values(
                array_filter($this->examen_ids, fn($e) => $e !== $id)
            );
        } else {
            $this->examen_ids[] = $id;
        }

        // ✅ FIX PRINCIPAL : on ne touche PAS à ue_id / cours_id / cours_list / ues
        // On recharge juste les étudiants et les notes si le contexte est complet
        $this->resetEtudiants();
        if ($this->specialite_id && !empty($this->examen_ids) && $this->cours_id) {
            $this->chargerEtudiantsEtNotes();
        }
    }

    // ─── Rechargement des UEs ─────────────────────────────────────────────────

    private function reloadUes(): void
    {
        if (!$this->specialite_id) {
            $this->ues = [];
            return;
        }

        $this->ues = Ue::where('specialite_id', $this->specialite_id)
                       ->where('status', 'Success')
                       ->orderBy('name')
                       ->get();
    }

    // ─── Setter de note individuelle ──────────────────────────────────────────

    public function setNote(int $etudiantId, int $examenId, string $type, $value): void
    {
        $this->notes[$etudiantId][$examenId][$type] =
            ($value !== '' && $value !== null) ? (float) $value : null;
    }

    // ─── Helpers privés ────────────────────────────────────────────────────────

    private function resetEtudiants(): void
    {
        $this->etudiants = [];
        $this->notes     = [];
    }

    private function chargerEtudiantsEtNotes(): void
    {
        $this->etudiants = User::where('specialite_id', $this->specialite_id)
            ->whereIn('role', ['student', 'etudiant'])
            ->where('status', 'Success')
            ->orderBy('name')
            ->get();

        $existingNotes = Note::whereIn('examen_id', $this->examen_ids)
            ->whereIn('etudiant_id', $this->etudiants->pluck('id'))
            ->where('cours_id', $this->cours_id)
            ->get();

        foreach ($this->etudiants as $etudiant) {
            foreach ($this->examen_ids as $examen_id) {
                $note = $existingNotes->first(
                    fn($n) => $n->etudiant_id == $etudiant->id
                           && $n->examen_id   == $examen_id
                           && $n->cours_id    == $this->cours_id
                );
                $this->notes[$etudiant->id][$examen_id] = [
                    'cc'   => $note?->cc   ?? null,
                    'exam' => $note?->exam ?? null,
                ];
            }
        }
    }

    // ─── Sauvegarde ────────────────────────────────────────────────────────────

    public function saveNotes(): void
    {
        if (empty($this->examen_ids) || empty($this->etudiants) || !$this->cours_id) return;

        $rules = [];
        foreach ($this->etudiants as $etudiant) {
            foreach ($this->examen_ids as $examen_id) {
                $rules["notes.{$etudiant->id}.{$examen_id}.cc"]   = 'nullable|numeric|min:0|max:20';
                $rules["notes.{$etudiant->id}.{$examen_id}.exam"] = 'nullable|numeric|min:0|max:20';
            }
        }

        $this->validate($rules, [], [
            'notes.*.*.cc'   => 'Note CC',
            'notes.*.*.exam' => 'Note Examen',
        ]);

        try {
            foreach ($this->etudiants as $etudiant) {
                foreach ($this->examen_ids as $examen_id) {
                    $cc   = $this->notes[$etudiant->id][$examen_id]['cc']   ?? null;
                    $exam = $this->notes[$etudiant->id][$examen_id]['exam'] ?? null;

                    Note::updateOrCreate(
                        [
                            'examen_id'   => $examen_id,
                            'etudiant_id' => $etudiant->id,
                            'cours_id'    => $this->cours_id,
                        ],
                        [
                            'cc'   => ($cc   !== null && $cc   !== '') ? (float) $cc   : null,
                            'exam' => ($exam !== null && $exam !== '') ? (float) $exam : null,
                        ]
                    );
                }
            }

            $this->showSuccessNotification('Notes enregistrées avec succès !');

        } catch (\Exception $e) {
            logger('Erreur saveNotes: ' . $e->getMessage());
            $this->notificationMessage = "Erreur lors de l'enregistrement.";
            $this->notificationType    = 'error';
            $this->showNotification    = true;
        }
    }

    private function showSuccessNotification(string $message): void
    {
        $this->notificationMessage = $message;
        $this->notificationType    = 'success';
        $this->showNotification    = true;
    }

    // ─── Compteurs & calculs ───────────────────────────────────────────────────

    public function getMoyenne($etudiant_id): ?float
    {
        $totals = [];
        foreach ($this->examen_ids as $examen_id) {
            $cc   = $this->notes[$etudiant_id][$examen_id]['cc']   ?? null;
            $exam = $this->notes[$etudiant_id][$examen_id]['exam'] ?? null;
            if ($cc !== null && $cc !== '' && $exam !== null && $exam !== '') {
                $totals[] = ((float) $cc * 0.4) + ((float) $exam * 0.6);
            }
        }
        return count($totals) > 0
            ? round(array_sum($totals) / count($totals), 2)
            : null;
    }

    public function getStatut($moyenne): string
    {
        if ($moyenne === null) return 'En attente';
        return $moyenne >= 10 ? 'Passé' : 'Échec';
    }

    public function getSelectedExamens()
    {
        return collect($this->examens)->whereIn('id', $this->examen_ids)->values();
    }

    public function getStats(): array
    {
        $passe = $echec = $attente = 0;
        foreach ($this->etudiants as $e) {
            $s = $this->getStatut($this->getMoyenne($e->id));
            if ($s === 'Passé')     $passe++;
            elseif ($s === 'Échec') $echec++;
            else                    $attente++;
        }
        $total = count($this->etudiants);
        return compact('passe', 'echec', 'attente', 'total');
    }
};
?>

<x-layouts.app header="true">
    @volt
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

        <!-- Header -->
        <div class="flex items-center justify-between mb-5">
            <div>
                <h1 class="text-2xl font-bold bg-gradient-to-r from-indigo-600 to-purple-600 bg-clip-text text-transparent">
                    Gestion des Notes
                </h1>
                <p class="text-sm text-gray-400 mt-0.5">Saisissez les notes de CC et d'Examen par cours et par étudiant</p>
            </div>
            <button wire:click="$toggle('filtersOpen')"
                class="flex items-center gap-2 text-sm text-indigo-600 bg-indigo-50 px-4 py-2 rounded-xl hover:bg-indigo-100 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707L13 13.414V19a1 1 0 01-.553.894l-4 2A1 1 0 017 21v-7.586L3.293 6.707A1 1 0 013 6V4z" />
                </svg>
                {{ $filtersOpen ? 'Masquer filtres' : 'Afficher filtres' }}
            </button>
        </div>

        <!-- ─── Filtres ─── -->
        @if ($filtersOpen)
        <div class="bg-white rounded-2xl shadow-lg p-5 mb-6">

            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3 mb-5">

                <!-- Cycle -->
                <div>
                    <label class="block text-xs font-medium text-gray-500 mb-1">Cycle</label>
                    <select wire:model.live="cycle_id"
                        class="w-full text-sm p-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white">
                        <option value="">— Cycle —</option>
                        @foreach ($cycles as $cycle)
                            <option value="{{ $cycle->id }}">{{ $cycle->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Département — se recrée quand cycle change -->
                <div wire:key="dep-select-{{ $cycle_id ?? 'none' }}">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Département</label>
                    <select wire:model.live="departement_id"
                        class="w-full text-sm p-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$cycle_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$cycle_id)>
                        <option value="">— Dép. —</option>
                        @foreach ($departements as $dep)
                            <option value="{{ $dep->id }}">{{ $dep->nom }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Filière — se recrée quand département change -->
                <div wire:key="filiere-select-{{ $departement_id ?? 'none' }}">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Filière</label>
                    <select wire:model.live="filiere_id"
                        class="w-full text-sm p-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$departement_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$departement_id)>
                        <option value="">— Filière —</option>
                        @foreach ($filieres as $filiere)
                            <option value="{{ $filiere->id }}">{{ $filiere->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Spécialité — se recrée quand filière change -->
                <div wire:key="specialite-select-{{ $filiere_id ?? 'none' }}">
                    <label class="block text-xs font-medium text-gray-500 mb-1">Spécialité</label>
                    <select wire:model.live="specialite_id"
                        class="w-full text-sm p-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$filiere_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$filiere_id)>
                        <option value="">— Spécialité —</option>
                        @foreach ($specialites as $specialite)
                            <option value="{{ $specialite->id }}">{{ $specialite->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- UE — se recrée quand spécialité change -->
                <div wire:key="ue-select-{{ $specialite_id ?? 'none' }}">
                    <label class="block text-xs font-medium text-gray-500 mb-1">
                        UE
                        @if ($specialite_id && count($ues) > 0)
                            <span class="text-indigo-400 text-[10px] ml-1">{{ count($ues) }} dispo.</span>
                        @endif
                    </label>
                    <select wire:model.live="ue_id"
                        class="w-full text-sm p-2 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$specialite_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$specialite_id)>
                        <option value="">— UE —</option>
                        @foreach ($ues as $ue)
                            <option value="{{ $ue->id }}">{{ $ue->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Cours — se recrée quand UE change -->
                <div wire:key="cours-select-{{ $ue_id ?? 'none' }}">
                    <label class="block text-xs font-medium text-gray-500 mb-1">
                        Cours <span class="text-red-400">*</span>
                        @if ($ue_id && count($cours_list) > 0)
                            <span class="text-indigo-400 text-[10px] ml-1">{{ count($cours_list) }} dispo.</span>
                        @endif
                    </label>
                    <select wire:model.live="cours_id"
                        class="w-full text-sm p-2 border rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white transition
                               {{ !$ue_id ? 'opacity-50 cursor-not-allowed border-gray-300' : '' }}
                               {{ $cours_id ? 'border-indigo-400 ring-1 ring-indigo-300' : 'border-gray-300' }}"
                        @disabled(!$ue_id)>
                        <option value="">— Choisissez un cours —</option>
                        @foreach ($cours_list as $cours)
                            <option value="{{ $cours->id }}">{{ $cours->name }}</option>
                        @endforeach
                    </select>
                    @if ($ue_id && count($cours_list) === 0)
                        <p class="text-xs text-amber-500 mt-1 italic">Aucun cours actif pour cette UE.</p>
                    @endif
                </div>
            </div>

            <!-- Chips multi-examens -->
            <div>
                <label class="block text-xs font-medium text-gray-500 mb-2">
                    Examens
                    @if (!$cycle_id)
                        <span class="ml-1 text-gray-400 italic">— sélectionnez d'abord un cycle —</span>
                    @else
                        <span class="ml-1 text-indigo-500 font-semibold">
                            {{ count($examen_ids) > 0 ? count($examen_ids) . ' sélectionné(s)' : '— cliquez pour sélectionner —' }}
                        </span>
                    @endif
                </label>
                @if ($cycle_id && count($examens) > 0)
                    <div class="flex flex-wrap gap-2">
                        @foreach ($examens as $examen)
                            @php $selected = in_array($examen->id, $examen_ids); @endphp
                            <button wire:click="toggleExamen({{ $examen->id }})" type="button"
                                class="flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-medium border transition-all duration-150
                                    {{ $selected
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                        : 'bg-white text-gray-600 border-gray-300 hover:border-indigo-400 hover:text-indigo-600' }}">
                                @if ($selected)
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                    </svg>
                                @else
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                    </svg>
                                @endif
                                {{ $examen->titre }}
                                @if ($examen->date)
                                    <span class="{{ $selected ? 'text-indigo-200' : 'text-gray-400' }}">
                                        · {{ \Carbon\Carbon::parse($examen->date)->format('d/m/y') }}
                                    </span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                @elseif ($cycle_id && count($examens) === 0)
                    <p class="text-xs text-gray-400 italic">Aucun examen trouvé pour ce cycle.</p>
                @endif
            </div>
        </div>
        @endif

        <!-- ─── Bandeau cours actif ─── -->
        @if ($cours_id && !empty($examen_ids) && $specialite_id)
            @php $coursActif = collect($cours_list)->firstWhere('id', $cours_id); @endphp
            <div class="flex flex-wrap items-center gap-3 mb-4 bg-indigo-50 border border-indigo-200 rounded-xl px-4 py-2.5 text-sm">
                <span class="text-indigo-500 font-semibold flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                    {{ $coursActif?->name ?? 'Cours sélectionné' }}
                </span>
                <span class="text-gray-400">·</span>
                <span class="text-gray-500">Notes spécifiques à ce cours</span>
                @foreach ($this->getSelectedExamens() as $ex)
                    <span class="bg-white border border-indigo-200 text-indigo-600 text-xs px-2.5 py-1 rounded-full font-medium">
                        {{ $ex->titre }}
                    </span>
                @endforeach
            </div>
        @endif

        <!-- ─── Tableau de saisie ─── -->
        @if (!empty($examen_ids) && $specialite_id && $cours_id && count($etudiants) > 0)

            @php $stats = $this->getStats(); @endphp

            <!-- Stats -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-5 mb-6">
                <div class="bg-white rounded-2xl shadow p-5 text-center border-l-4 border-indigo-400">
                    <p class="text-sm text-gray-500 mb-1">Étudiants</p>
                    <p class="text-3xl font-bold text-indigo-600">{{ $stats['total'] }}</p>
                    <p class="text-xs text-gray-400 mt-1">inscrits</p>
                </div>
                <div class="bg-white rounded-2xl shadow p-5 text-center border-l-4 border-green-400">
                    <p class="text-sm text-gray-500 mb-1">Passés</p>
                    <p class="text-3xl font-bold text-green-600">{{ $stats['passe'] }}</p>
                    <p class="text-xs text-green-400 mt-1">
                        {{ $stats['total'] > 0 ? round(($stats['passe'] / $stats['total']) * 100) : 0 }}%
                    </p>
                </div>
                <div class="bg-white rounded-2xl shadow p-5 text-center border-l-4 border-red-400">
                    <p class="text-sm text-gray-500 mb-1">Échecs</p>
                    <p class="text-3xl font-bold text-red-600">{{ $stats['echec'] }}</p>
                    <p class="text-xs text-red-400 mt-1">
                        {{ $stats['total'] > 0 ? round(($stats['echec'] / $stats['total']) * 100) : 0 }}%
                    </p>
                </div>
                <div class="bg-white rounded-2xl shadow p-5 text-center border-l-4 border-yellow-400">
                    <p class="text-sm text-gray-500 mb-1">En attente</p>
                    <p class="text-3xl font-bold text-yellow-500">{{ $stats['attente'] }}</p>
                    <p class="text-xs text-yellow-400 mt-1">
                        {{ $stats['total'] > 0 ? round(($stats['attente'] / $stats['total']) * 100) : 0 }}%
                    </p>
                </div>
            </div>

            <!-- Tableau -->
            <div class="bg-white rounded-2xl shadow-lg p-8">
                <div class="flex items-center justify-between mb-6 flex-wrap gap-3">
                    <h2 class="text-xl font-semibold text-gray-800">Saisie des notes</h2>
                    <div class="flex items-center gap-3 flex-wrap">
                        @foreach ($this->getSelectedExamens() as $ex)
                            <span class="flex items-center gap-1.5 text-xs bg-indigo-50 text-indigo-600 px-3 py-1 rounded-full font-medium">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                {{ $ex->titre }}
                            </span>
                        @endforeach
                        <span class="flex items-center gap-1.5 text-xs bg-blue-50 text-blue-600 px-3 py-1 rounded-full font-medium">
                            <span class="w-2 h-2 rounded-full bg-blue-400 inline-block"></span>CC / 20
                        </span>
                        <span class="flex items-center gap-1.5 text-xs bg-purple-50 text-purple-600 px-3 py-1 rounded-full font-medium">
                            <span class="w-2 h-2 rounded-full bg-purple-400 inline-block"></span>Examen / 20
                        </span>
                    </div>
                </div>

                <div wire:key="notes-wrap-{{ $cours_id }}-{{ implode('-', $examen_ids) }}">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-separate border-spacing-y-2">
                            <thead>
                                <tr class="bg-gray-50">
                                    <th class="p-4 text-sm font-semibold text-gray-600 rounded-l-xl">#</th>
                                    <th class="p-4 text-sm font-semibold text-gray-600">Matricule</th>
                                    <th class="p-4 text-sm font-semibold text-gray-600">Nom & Prénom</th>
                                    @foreach ($this->getSelectedExamens() as $ex)
                                        <th colspan="2"
                                            class="p-4 text-center text-sm font-semibold text-indigo-700 bg-indigo-50 rounded-xl">
                                            {{ $ex->titre }}
                                            @if ($ex->date)
                                                <span class="text-indigo-400 font-normal text-xs ml-1">
                                                    · {{ \Carbon\Carbon::parse($ex->date)->format('d/m/y') }}
                                                </span>
                                            @endif
                                        </th>
                                    @endforeach
                                    <th class="p-4 text-sm font-semibold text-gray-600 text-center rounded-r-xl">Statut</th>
                                </tr>
                                <tr class="bg-gray-50">
                                    <th colspan="3"></th>
                                    @foreach ($this->getSelectedExamens() as $ex)
                                        <th class="p-3 text-center text-xs font-semibold text-blue-600 bg-blue-50 rounded-l-lg w-36">
                                            <span class="flex items-center justify-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-blue-400 inline-block"></span>
                                                Note CC
                                            </span>
                                        </th>
                                        <th class="p-3 text-center text-xs font-semibold text-purple-600 bg-purple-50 rounded-r-lg w-36">
                                            <span class="flex items-center justify-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-purple-400 inline-block"></span>
                                                Note Exam
                                            </span>
                                        </th>
                                    @endforeach
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody wire:key="notes-table-{{ $cours_id }}-{{ implode('-', $examen_ids) }}">
                                @foreach ($etudiants as $index => $etudiant)
                                    @php
                                        $moyenne = $this->getMoyenne($etudiant->id);
                                        $statut  = $this->getStatut($moyenne);
                                    @endphp
                                    <tr wire:key="row-{{ $etudiant->id }}-{{ $cours_id }}"
                                        class="bg-gray-50 hover:bg-indigo-50 transition duration-150">

                                        <td class="p-4 text-gray-500 text-sm rounded-l-xl">{{ $index + 1 }}</td>

                                        <td class="p-4">
                                            <span class="font-mono text-xs bg-gray-100 px-2 py-1 rounded text-gray-600">
                                                {{ $etudiant->matricule ?? '—' }}
                                            </span>
                                        </td>

                                        <td class="p-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 text-xs font-bold flex-shrink-0">
                                                    {{ strtoupper(substr($etudiant->name, 0, 1)) }}
                                                </div>
                                                <p class="font-medium text-gray-800 text-sm">
                                                    {{ $etudiant->name }} {{ $etudiant->lastname }}
                                                </p>
                                            </div>
                                        </td>

                                        @foreach ($this->getSelectedExamens() as $ex)
                                            @php
                                                $ccVal   = $notes[$etudiant->id][$ex->id]['cc']   ?? null;
                                                $examVal = $notes[$etudiant->id][$ex->id]['exam'] ?? null;
                                                $hasCc   = $ccVal   !== null && $ccVal   !== '';
                                                $hasExam = $examVal !== null && $examVal !== '';
                                            @endphp

                                            <td class="p-4">
                                                <div class="relative">
                                                    <input type="number"
                                                        value="{{ $ccVal ?? '' }}"
                                                        wire:change="setNote({{ $etudiant->id }}, {{ $ex->id }}, 'cc', $event.target.value)"
                                                        min="0" max="20" step="0.25" placeholder="—"
                                                        class="w-full p-2 pl-3 pr-8 border rounded-lg text-sm
                                                               focus:ring-2 focus:ring-blue-500 focus:border-transparent
                                                               {{ $hasCc ? 'bg-blue-50 border-blue-300' : 'border-gray-300' }}" />
                                                    @if ($hasCc)
                                                        <svg class="absolute right-2 top-2.5 w-4 h-4 text-blue-500 pointer-events-none"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    @endif
                                                </div>
                                            </td>

                                            <td class="p-4">
                                                <div class="relative">
                                                    <input type="number"
                                                        value="{{ $examVal ?? '' }}"
                                                        wire:change="setNote({{ $etudiant->id }}, {{ $ex->id }}, 'exam', $event.target.value)"
                                                        min="0" max="20" step="0.25" placeholder="—"
                                                        class="w-full p-2 pl-3 pr-8 border rounded-lg text-sm
                                                               focus:ring-2 focus:ring-purple-500 focus:border-transparent
                                                               {{ $hasExam ? 'bg-purple-50 border-purple-300' : 'border-gray-300' }}" />
                                                    @if ($hasExam)
                                                        <svg class="absolute right-2 top-2.5 w-4 h-4 text-purple-500 pointer-events-none"
                                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                    @endif
                                                </div>
                                            </td>
                                        @endforeach

                                        <td class="p-4 rounded-r-xl text-center">
                                            @if ($statut === 'Passé')
                                                <span class="inline-flex flex-col items-center">
                                                    <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-700">Passé</span>
                                                    <span class="text-xs text-green-600 font-bold mt-1">{{ $moyenne }}/20</span>
                                                </span>
                                            @elseif ($statut === 'Échec')
                                                <span class="inline-flex flex-col items-center">
                                                    <span class="inline-block px-3 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-700">Échec</span>
                                                    <span class="text-xs text-red-500 font-bold mt-1">{{ $moyenne }}/20</span>
                                                </span>
                                            @else
                                                <span class="inline-block px-3 py-1 text-xs font-medium rounded-full bg-gray-100 text-gray-500">En attente</span>
                                            @endif
                                        </td>

                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Bouton Enregistrer -->
                <div class="mt-8 flex items-center justify-end gap-4">
                    @if ($showNotification)
                        <span x-data="{ show: true }"
                            x-init="setTimeout(() => { show = false; $wire.set('showNotification', false) }, 2000)"
                            x-show="show"
                            x-transition:enter="transition ease-out duration-200"
                            x-transition:enter-start="opacity-0 translate-x-2"
                            x-transition:enter-end="opacity-100 translate-x-0"
                            x-transition:leave="transition ease-in duration-150"
                            x-transition:leave-end="opacity-0"
                            class="flex items-center gap-2 text-sm font-medium
                                {{ $notificationType === 'success' ? 'text-green-600' : 'text-red-600' }}">
                            @if ($notificationType === 'success')
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                            @else
                                <svg class="w-4 h-4 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            @endif
                            {{ $notificationMessage }}
                        </span>
                    @endif

                    <button wire:click="saveNotes"
                        wire:loading.attr="disabled"
                        class="flex items-center gap-2 bg-indigo-600 text-white py-3 px-8 rounded-xl
                               hover:bg-indigo-700 transition duration-300 shadow-lg disabled:opacity-60">
                        <svg wire:loading wire:target="saveNotes"
                            class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                        </svg>
                        <svg wire:loading.remove wire:target="saveNotes"
                            class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4" />
                        </svg>
                        Enregistrer les notes
                    </button>
                </div>
            </div>

        @elseif (!empty($examen_ids) && $specialite_id && $cours_id && count($etudiants) === 0)
            <div class="bg-white rounded-2xl shadow p-12 text-center">
                <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <p class="text-gray-500 text-lg font-medium">Aucun étudiant trouvé</p>
                <p class="text-gray-400 text-sm mt-1">Aucun étudiant n'est inscrit dans cette spécialité.</p>
            </div>

        @elseif (!empty($examen_ids) && $specialite_id && !$cours_id)
            <div class="bg-white rounded-2xl shadow p-12 text-center border-2 border-dashed border-indigo-200">
                <svg class="w-16 h-16 text-indigo-200 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                </svg>
                <p class="text-gray-500 text-lg font-medium">Sélectionnez un cours</p>
                <p class="text-gray-400 text-sm mt-1">Chaque cours possède ses propres notes — choisissez un cours pour afficher le tableau.</p>
            </div>

        @elseif (!empty($examen_ids) && !$specialite_id)
            <div class="bg-white rounded-2xl shadow p-12 text-center border-2 border-dashed border-yellow-200">
                <svg class="w-16 h-16 text-yellow-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <p class="text-gray-500 text-lg font-medium">Spécialité requise</p>
                <p class="text-gray-400 text-sm mt-1">Veuillez sélectionner une spécialité pour afficher les étudiants.</p>
            </div>

        @else
            <div class="bg-white rounded-2xl shadow p-12 text-center border-2 border-dashed border-gray-200">
                <svg class="w-16 h-16 text-indigo-200 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
                <p class="text-gray-400 text-lg">Sélectionnez un cours, au moins un examen et une spécialité</p>
            </div>
        @endif

    </div>

    <!-- Toast notification globale -->
    @if ($showNotification)
        <div class="fixed top-6 right-6 z-50 max-w-sm w-full"
            x-data="{ show: true }"
            x-init="setTimeout(() => { show = false; $wire.set('showNotification', false); }, 3000)"
            x-show="show"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0">
            <div class="flex items-center gap-3 p-4 rounded-xl shadow-lg border-l-4
                {{ $notificationType === 'success'
                    ? 'bg-green-50 text-green-700 border-green-500'
                    : 'bg-red-50 text-red-700 border-red-500' }}">
                @if ($notificationType === 'success')
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                @else
                    <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                @endif
                <span class="text-sm font-medium">{{ $notificationMessage }}</span>
            </div>
        </div>
    @endif

    @endvolt
</x-layouts.app>