<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Clé API d'intégration (serveur-à-serveur), propre à l'établissement.
 *
 * Le secret complet n'est connu qu'au moment de la création (ou de la rotation)
 * et n'est jamais restocké : la base ne garde que son hash SHA-256. La clé agit
 * pour le compte de `user` (périmètre de ce compte) et n'ouvre que les scopes
 * de lecture qui lui sont accordés, via l'en-tête `X-Api-Key` sur `/api/v1`.
 */
class ApiKey extends Model
{
    /** Scopes de lecture reconnus (lecture seule — première version). */
    public const SCOPES = [
        'etablissement:read',
        'classes:read',
        'eleves:read',
    ];

    protected $fillable = ['user_id', 'nom', 'cle_hash', 'prefixe', 'scopes', 'expire_le', 'revoquee_le'];

    protected $casts = [
        'scopes' => 'array',
        'derniere_utilisation_at' => 'datetime',
        'expire_le' => 'datetime',
        'revoquee_le' => 'datetime',
    ];

    protected $hidden = ['cle_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Crée une clé pour $user et renvoie [modèle, secret_complet]. Le secret
     * complet n'est renvoyé qu'ici : à charge de l'appelant de le montrer une
     * seule fois.
     *
     * @param  string[]  $scopes
     * @return array{0: self, 1: string}
     */
    public static function generer(User $user, string $nom, array $scopes, ?string $tenant, ?Carbon $expire = null): array
    {
        $secret = bin2hex(random_bytes(20)); // 40 caractères hex, sans séparateur

        $cle = new self([
            'user_id' => $user->id,
            'nom' => $nom,
            'scopes' => array_values(array_intersect($scopes, self::SCOPES)),
            'expire_le' => $expire,
            'cle_hash' => '',
            'prefixe' => '',
        ]);
        $cle->save();

        $complete = self::composer($tenant, $cle->id, $secret);
        $cle->forceFill([
            'cle_hash' => hash('sha256', $secret),
            'prefixe' => substr($complete, 0, 20),
        ])->save();

        return [$cle, $complete];
    }

    /** Régénère le secret d'une clé existante et renvoie le secret complet. */
    public function regenerer(?string $tenant): string
    {
        $secret = bin2hex(random_bytes(20));
        $complete = self::composer($tenant, $this->id, $secret);

        $this->forceFill([
            'cle_hash' => hash('sha256', $secret),
            'prefixe' => substr($complete, 0, 20),
            'revoquee_le' => null,
        ])->save();

        return $complete;
    }

    /** Clé complète présentée au client : `ak_<TENANT>_<id>_<secret>`. */
    private static function composer(?string $tenant, int $id, string $secret): string
    {
        $t = preg_replace('/[^A-Za-z0-9]/', '', (string) ($tenant ?: 'X')) ?: 'X';

        return 'ak_'.strtoupper($t).'_'.$id.'_'.$secret;
    }

    /**
     * Résout une clé présentée vers son modèle, si le hash correspond. Ne juge
     * ni la révocation ni l'expiration : le garde s'en charge pour distinguer
     * les messages d'erreur.
     */
    public static function resoudre(?string $presentee): ?self
    {
        if (! $presentee || ! str_starts_with($presentee, 'ak_')) {
            return null;
        }

        $parts = explode('_', $presentee);
        if (count($parts) !== 4) {
            return null;
        }

        [, , $id, $secret] = $parts;
        if (! ctype_digit($id) || ! ctype_xdigit($secret)) {
            return null;
        }

        $cle = self::find((int) $id);
        if (! $cle || ! hash_equals($cle->cle_hash, hash('sha256', $secret))) {
            return null;
        }

        return $cle;
    }

    public function estRevoquee(): bool
    {
        return $this->revoquee_le !== null;
    }

    public function estExpiree(): bool
    {
        return $this->expire_le !== null && $this->expire_le->isPast();
    }

    /** @return bool le scope demandé est-il accordé ? */
    public function couvre(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }
}
