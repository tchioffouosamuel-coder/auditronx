<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Section;
use App\Models\Systeme;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Sections d'un système d'enseignement (Système → Section → Spécialité).
 *
 * Chaque établissement crée ses sections sous un système qu'il a activé : les
 * écritures sont refusées tant que le système est inactif, écho du garde-fou
 * « activez-le avant de gérer ses éléments » de l'écran.
 */
class SectionController extends Controller
{
    public function index(Request $request)
    {
        $sections = Section::withCount('specialites')
            ->when($request->filled('systeme_id'), fn ($q) => $q->where('systeme_id', $request->query('systeme_id')))
            ->orderBy('ordre')
            ->orderBy('code')
            ->paginate(50);

        return response()->json($sections);
    }

    public function store(Request $request)
    {
        $data = $this->valide($request);
        $this->exigeSystemeActif($data['systeme_id']);

        return response()->json(Section::create($data), 201);
    }

    public function show(Section $section)
    {
        return response()->json($section->loadCount('specialites'));
    }

    public function update(Request $request, Section $section)
    {
        $data = $this->valide($request, $section);
        $this->exigeSystemeActif($data['systeme_id']);

        $section->update($data);

        return response()->json($section);
    }

    /**
     * Supprimer une section ne détruit pas ses spécialités : la contrainte est
     * `nullOnDelete`, elles sont simplement détachées (section_id = null).
     */
    public function destroy(Section $section)
    {
        $section->delete();

        return response()->json(status: 204);
    }

    /** @return array<string, mixed> */
    private function valide(Request $request, ?Section $section = null): array
    {
        $data = $request->validate([
            'systeme_id' => ['required', 'integer', 'exists:systemes,id'],
            'code' => [
                'nullable', 'string', 'max:50',
                Rule::unique('sections', 'code')
                    ->where('systeme_id', $request->input('systeme_id'))
                    ->ignore($section?->id),
            ],
            'nom' => [
                'required', 'string', 'max:255',
                Rule::unique('sections', 'nom')
                    ->where('systeme_id', $request->input('systeme_id'))
                    ->ignore($section?->id),
            ],
            'actif' => ['nullable', 'boolean'],
            'ordre' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], ['nom.unique' => 'Une section porte déjà ce nom.']);

        // Le nom suffit : le code s'en déduit et la section se range à la suite
        // des autres. Une modification garde ce qui existe.
        $data['code'] = $data['code'] ?? $section?->code ?? $this->codeDepuis($data['nom'], $data['systeme_id']);
        $data['ordre'] = $data['ordre'] ?? $section?->ordre
            ?? min(999, (int) Section::where('systeme_id', $data['systeme_id'])->max('ordre') + 1);
        $data['actif'] = $data['actif'] ?? true;

        return $data;
    }

    /** « Économie sociale » → « ECONOMIE-SOCIALE », suffixé si le code est déjà pris. */
    private function codeDepuis(string $nom, int $systemeId): string
    {
        $base = Str::upper(Str::limit(Str::slug($nom), 45, '')) ?: 'SECTION';
        $code = $base;

        for ($n = 2; Section::where('systeme_id', $systemeId)->where('code', $code)->exists(); $n++) {
            $code = "{$base}-{$n}";
        }

        return $code;
    }

    private function exigeSystemeActif(int $systemeId): void
    {
        if (! Systeme::whereKey($systemeId)->where('actif', true)->exists()) {
            throw ValidationException::withMessages([
                'systeme_id' => ['Activez le système avant de gérer ses éléments.'],
            ]);
        }
    }
}
