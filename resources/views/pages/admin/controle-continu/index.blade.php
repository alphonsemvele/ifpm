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

name('admin.controle-continu.index');
middleware(['auth', 'verified']);

new class extends Component {

    // Filtres en cascade
    public $cycle_id       = null;
    public $departement_id = null;
    public $filiere_id     = null;
    public $specialite_id  = null;
    public $ue_id          = null;
    public $cours_id       = null;
    public $examen_id      = null;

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
    public $notes     = [];

    // Notification
    public bool   $showNotification    = false;
    public string $notificationMessage = '';
    public string $notificationType    = 'success';

    public function mount()
    {
        $this->cycles  = Cycle::where('status', 'Success')->get();
        $this->examens = Examen::orderBy('titre')->get();
    }

    // ─── Cascades ──────────────────────────────────────────────────────────────

    public function updatedCycleId($value)
    {
        $this->departement_id = null;
        $this->filiere_id     = null;
        $this->specialite_id  = null;
        $this->ue_id          = null;
        $this->cours_id       = null;
        $this->etudiants      = [];
        $this->notes          = [];

        $this->departements = $value
            ? Departement::where('cycle_id', $value)->get()
            : [];
        $this->filieres   = [];
        $this->specialites = [];
        $this->ues         = [];
        $this->cours_list  = [];
    }

    public function updatedDepartementId($value)
    {
        $this->filiere_id    = null;
        $this->specialite_id = null;
        $this->ue_id         = null;
        $this->cours_id      = null;
        $this->etudiants     = [];
        $this->notes         = [];

        $this->filieres    = $value
            ? Filiere::where('departement_id', $value)->where('status', 'Success')->get()
            : [];
        $this->specialites = [];
        $this->ues         = [];
        $this->cours_list  = [];
    }

    public function updatedFiliereId($value)
    {
        $this->specialite_id = null;
        $this->ue_id         = null;
        $this->cours_id      = null;
        $this->etudiants     = [];
        $this->notes         = [];

        $this->specialites = $value
            ? Specialite::where('filiere_id', $value)->where('status', 'Success')->get()
            : [];
        $this->ues        = [];
        $this->cours_list = [];
    }

    public function updatedSpecialiteId($value)
    {
        $this->ue_id     = null;
        $this->cours_id  = null;
        $this->etudiants = [];
        $this->notes     = [];

        $this->ues = $value
            ? Ue::where('specialite_id', $value)->where('status', 'Success')->get()
            : [];
        $this->cours_list = [];
    }

    public function updatedUeId($value)
    {
        $this->cours_id  = null;
        $this->etudiants = [];
        $this->notes     = [];

        $this->cours_list = $value
            ? Cour::where('ue_id', $value)->where('status', 'Success')->get()
            : [];
    }

    public function updatedCoursId($value)
    {
        $this->etudiants = [];
        $this->notes     = [];
    }

    public function updatedExamenId($value)
    {
        $this->etudiants = [];
        $this->notes     = [];

        if (!$value || !$this->specialite_id) return;

        $this->etudiants = User::where('specialite_id', $this->specialite_id)
            ->whereIn('role', ['student', 'etudiant'])
            ->where('status', 'Success')
            ->orderBy('name')
            ->get();

        // Charger les notes CC existantes
        $existing = Note::where('examen_id', $value)
            ->whereIn('etudiant_id', $this->etudiants->pluck('id'))
            ->get()
            ->keyBy('etudiant_id');

        foreach ($this->etudiants as $etudiant) {
            $this->notes[$etudiant->id] = isset($existing[$etudiant->id])
                ? $existing[$etudiant->id]->cc
                : null;
        }
    }

    // ─── Sauvegarde ────────────────────────────────────────────────────────────

    public function saveNotes()
    {
        if (!$this->examen_id || empty($this->etudiants)) return;

        $rules = [];
        foreach ($this->etudiants as $etudiant) {
            $rules["notes.{$etudiant->id}"] = 'nullable|numeric|min:0|max:20';
        }
        $this->validate($rules, [], ['notes.*' => 'Note CC']);

        try {
            foreach ($this->notes as $etudiant_id => $cc_value) {
                Note::updateOrCreate(
                    [
                        'examen_id'   => $this->examen_id,
                        'etudiant_id' => $etudiant_id,
                    ],
                    [
                        'cc'       => $cc_value !== '' ? $cc_value : null,
                        'cours_id' => $this->cours_id,
                    ]
                );
            }

            $this->showSuccessNotification('Notes CC enregistrées avec succès !');
        } catch (\Exception $e) {
            logger('Erreur saveNotes CC: ' . $e->getMessage());
            $this->notificationMessage = 'Erreur lors de l\'enregistrement.';
            $this->notificationType    = 'error';
            $this->showNotification    = true;
        }
    }

    private function showSuccessNotification(string $message)
    {
        $this->notificationMessage = $message;
        $this->notificationType    = 'success';
        $this->showNotification    = true;
    }

    public function getNotesCcRempliesCount(): int
    {
        return collect($this->notes)->filter(fn($v) => $v !== null && $v !== '')->count();
    }
};
?>

<x-layouts.app header="true">
    @volt
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">

        <!-- Header -->
        <header class="mb-10 text-center">
         
            <h1 class="text-4xl font-bold bg-gradient-to-r from-indigo-600 to-purple-600 bg-clip-text text-transparent">
                Contrôle Continu
            </h1>
            <p class="mt-2 text-gray-500">Saisissez les notes de contrôle continu par examen</p>
        </header>

        <!-- ─── Filtres ─── -->
        <div class="bg-white rounded-2xl shadow-lg p-8 mb-8">
            <h2 class="text-lg font-semibold text-gray-700 mb-6 flex items-center gap-2">
                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2a1 1 0 01-.293.707L13 13.414V19a1 1 0 01-.553.894l-4 2A1 1 0 017 21v-7.586L3.293 6.707A1 1 0 013 6V4z" />
                </svg>
                Sélection
            </h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">

                <!-- Cycle -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Cycle</label>
                    <select wire:model.live="cycle_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white">
                        <option value="">— Choisir un cycle —</option>
                        @foreach ($cycles as $cycle)
                            <option value="{{ $cycle->id }}">{{ $cycle->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Département -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Département</label>
                    <select wire:model.live="departement_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$cycle_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$cycle_id)>
                        <option value="">— Choisir un département —</option>
                        @foreach ($departements as $dep)
                            <option value="{{ $dep->id }}">{{ $dep->nom }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Filière -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Filière</label>
                    <select wire:model.live="filiere_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$departement_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$departement_id)>
                        <option value="">— Choisir une filière —</option>
                        @foreach ($filieres as $filiere)
                            <option value="{{ $filiere->id }}">{{ $filiere->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Spécialité -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Spécialité</label>
                    <select wire:model.live="specialite_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$filiere_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$filiere_id)>
                        <option value="">— Choisir une spécialité —</option>
                        @foreach ($specialites as $specialite)
                            <option value="{{ $specialite->id }}">{{ $specialite->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- UE -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Unité d'Enseignement</label>
                    <select wire:model.live="ue_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$specialite_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$specialite_id)>
                        <option value="">— Choisir une UE —</option>
                        @foreach ($ues as $ue)
                            <option value="{{ $ue->id }}">{{ $ue->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Cours -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Cours</label>
                    <select wire:model.live="cours_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white
                               {{ !$ue_id ? 'opacity-50 cursor-not-allowed' : '' }}"
                        @disabled(!$ue_id)>
                        <option value="">— Choisir un cours —</option>
                        @foreach ($cours_list as $cours)
                            <option value="{{ $cours->id }}">{{ $cours->name }}</option>
                        @endforeach
                    </select>
                </div>

                <!-- Examen — toujours actif, tous les examens -->
                <div>
                    <label class="block text-sm font-medium text-gray-600 mb-1">Examen</label>
                    <select wire:model.live="examen_id"
                        class="w-full p-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white">
                        <option value="">— Choisir un examen —</option>
                        @foreach ($examens as $examen)
                            <option value="{{ $examen->id }}">{{ $examen->titre }}</option>
                        @endforeach
                    </select>
                </div>

            </div>
        </div>

        <!-- ─── Tableau de saisie ─── -->
        @if ($examen_id && $specialite_id && count($etudiants) > 0)

            <!-- Résumé -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5 mb-6">
                <div class="bg-white rounded-2xl shadow p-5 text-center">
                    <p class="text-sm text-gray-500 mb-1">Étudiants</p>
                    <p class="text-3xl font-bold text-indigo-600">{{ count($etudiants) }}</p>
                </div>
                <div class="bg-white rounded-2xl shadow p-5 text-center">
                    <p class="text-sm text-gray-500 mb-1">Notes saisies</p>
                    <p class="text-3xl font-bold text-green-600">{{ $this->getNotesCcRempliesCount() }}</p>
                </div>
                <div class="bg-white rounded-2xl shadow p-5 text-center">
                    <p class="text-sm text-gray-500 mb-1">Restantes</p>
                    <p class="text-3xl font-bold text-yellow-500">
                        {{ count($etudiants) - $this->getNotesCcRempliesCount() }}
                    </p>
                </div>
            </div>

            <!-- Tableau -->
            <div class="bg-white rounded-2xl shadow-lg p-8">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-semibold text-gray-800">Saisie des notes — CC</h2>
                    <span class="text-xs bg-indigo-50 text-indigo-600 px-3 py-1 rounded-full font-medium">
                        Note sur 20
                    </span>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-separate border-spacing-y-2">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="p-4 text-sm font-semibold text-gray-600 rounded-l-xl">#</th>
                                <th class="p-4 text-sm font-semibold text-gray-600">Matricule</th>
                                <th class="p-4 text-sm font-semibold text-gray-600">Nom & Prénom</th>
                                <th class="p-4 text-sm font-semibold text-gray-600 rounded-r-xl w-48">
                                    Note CC <span class="text-gray-400 font-normal">(/ 20)</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($etudiants as $index => $etudiant)
                                <tr class="bg-gray-50 hover:bg-indigo-50 transition duration-150">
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
                                    <td class="p-4 rounded-r-xl">
                                        <div class="relative">
                                            <input
                                                type="number"
                                                wire:model.defer="notes.{{ $etudiant->id }}"
                                                min="0"
                                                max="20"
                                                step="0.25"
                                                placeholder="—"
                                                class="w-full p-2 pl-3 pr-10 border border-gray-300 rounded-lg text-sm
                                                       focus:ring-2 focus:ring-indigo-500 focus:border-transparent
                                                       @if(!is_null($notes[$etudiant->id] ?? null) && ($notes[$etudiant->id] ?? '') !== '')
                                                           bg-green-50 border-green-300
                                                       @endif"
                                            />
                                            @if(!is_null($notes[$etudiant->id] ?? null) && ($notes[$etudiant->id] ?? '') !== '')
                                                <svg class="absolute right-2 top-2.5 w-4 h-4 text-green-500 pointer-events-none"
                                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M5 13l4 4L19 7" />
                                                </svg>
                                            @endif
                                        </div>
                                        @error("notes.{$etudiant->id}")
                                            <p class="text-xs text-red-500 mt-1">{{ $message }}</p>
                                        @enderror
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Bouton Enregistrer -->
                <div class="mt-8 flex justify-end">
                    <button wire:click="saveNotes"
                        wire:loading.attr="disabled"
                        class="flex items-center gap-2 bg-indigo-600 text-white py-3 px-8 rounded-xl
                               hover:bg-indigo-700 transition duration-300 shadow-lg disabled:opacity-60">
                        <svg wire:loading wire:target="saveNotes"
                            class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10"
                                stroke="currentColor" stroke-width="4"></circle>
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

        @elseif ($examen_id && $specialite_id && count($etudiants) === 0)
            <div class="bg-white rounded-2xl shadow p-12 text-center">
                <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
                <p class="text-gray-500 text-lg font-medium">Aucun étudiant trouvé</p>
                <p class="text-gray-400 text-sm mt-1">Aucun étudiant n'est inscrit dans cette spécialité.</p>
            </div>

        @elseif ($examen_id && !$specialite_id)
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
                <p class="text-gray-400 text-lg">Sélectionnez un examen et une spécialité pour afficher les étudiants</p>
            </div>
        @endif

    </div>

    <!-- Toast notification -->
    @if ($showNotification)
        <div class="fixed top-6 right-6 z-50 max-w-sm w-full"
            x-data="{ show: true }"
            x-init="setTimeout(() => { show = false; $wire.set('showNotification', false); }, 3500)"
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