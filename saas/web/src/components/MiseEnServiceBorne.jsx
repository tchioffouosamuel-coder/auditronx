import { useState } from "react";
import { useTenant } from "../context/TenantContext";
import BlocCommandes from "./BlocCommandes";

/**
 * Fiche de mise en service d'une borne : le token fraîchement émis, et le bloc
 * de commandes à coller dans le moniteur série de la borne.
 *
 * La mise en service passait par deux `curl` et une recopie à la main du code
 * d'établissement et d'un token de cinquante caractères. Deux pièges s'y
 * cachaient : un code d'établissement erroné fait écrire les pointages dans la
 * base d'un autre lycée, et un token recopié de travers laisse une borne
 * muette que seul son journal série explique. Ici le backoffice connaît le
 * code et vient d'émettre le token : il compose le bloc lui-même.
 *
 * Le SSID et le mot de passe WiFi ne servent qu'à composer ce bloc côté
 * navigateur. Ils ne sont jamais envoyés à l'API : le réseau du site ne la
 * concerne pas, et un mot de passe WiFi stocké sans raison est un mot de passe
 * de plus à protéger.
 */
export default function MiseEnServiceBorne({ device, token }) {
  const { code } = useTenant();
  const [reseaux, setReseaux] = useState(() =>
    Array.from({ length: 5 }, () => ({ ssid: "", motDePasse: "" })),
  );

  const label = device?.label || device?.device_uuid || "";

  const modifierReseau = (index, champ, valeur) => {
    setReseaux((actuels) =>
      actuels.map((reseau, i) =>
        i === index ? { ...reseau, [champ]: valeur } : reseau,
      ),
    );
  };

  const commandesWifi = reseaux.flatMap((reseau, index) => {
    const numero = index + 1;
    const suffixe = index === 0 ? "" : numero;
    if (index === 0) {
      return [
        reseau.ssid.trim()
          ? `set ssid ${reseau.ssid.trim()}`
          : "set ssid VOTRE_RESEAU_WIFI",
        reseau.motDePasse
          ? `set wifi ${reseau.motDePasse}`
          : "set wifi VOTRE_MOT_DE_PASSE_WIFI",
      ];
    }

    return reseau.ssid.trim() && reseau.motDePasse
      ? [
          `set ssid${suffixe} ${reseau.ssid.trim()}`,
          `set wifi${suffixe} ${reseau.motDePasse}`,
        ]
      : [];
  });

  const lignes = [
    `set tenant ${code}`,
    `set token ${token}`,
    ...commandesWifi,
    label ? `set label ${label}` : null,
    "show",
    "reboot",
  ].filter(Boolean);

  const complet = reseaux.every(
    ({ ssid, motDePasse }) => Boolean(ssid.trim()) === Boolean(motDePasse),
  ) && Boolean(reseaux[0].ssid.trim() && reseaux[0].motDePasse);

  return (
    <div className="space-y-4">
      {/*
        Le token ne sera plus jamais affiché : l'API n'en conserve qu'une
        empreinte. Le dire ici évite de fermer la fenêtre trop vite et de
        devoir en émettre un autre.
      */}
      <div className="rounded-2xl border border-gold-300 bg-gold-100 p-3">
        <div className="flex items-center gap-1.5 text-sm font-bold text-gold-700">
          <span aria-hidden="true" className="material-symbols-rounded text-[18px]">
            key
          </span>
          Token affiché une seule fois
        </div>
        <p className="mt-1 text-xs text-ink-600">
          L’API n’en garde qu’une empreinte. Si vous le perdez, il faudra en
          générer un nouveau, ce qui invalide celui-ci.
        </p>
        <code className="mt-2 block overflow-x-auto rounded-xl bg-white px-3 py-2 font-mono text-xs break-all text-ink-800">
          {token}
        </code>
      </div>

      <div className="space-y-3">
        {reseaux.map((reseau, index) => (
          <div key={index} className="grid gap-3 sm:grid-cols-2">
            <label className="block text-sm">
              <span className="field-label">
                Réseau WiFi {index + 1}{index === 0 ? " (principal)" : ""}
              </span>
              <input
                type="text"
                value={reseau.ssid}
                onChange={(e) =>
                  modifierReseau(index, "ssid", e.target.value)
                }
                placeholder={index === 0 ? "ex. Auditron" : "facultatif"}
                className="field w-full"
              />
            </label>
            <label className="block text-sm">
              <span className="field-label">
                Mot de passe WiFi {index + 1}
              </span>
              <input
                type="text"
                value={reseau.motDePasse}
                onChange={(e) =>
                  modifierReseau(index, "motDePasse", e.target.value)
                }
                placeholder={
                  index === 0
                    ? "à recopier dans la borne"
                    : "facultatif"
                }
                className="field w-full"
              />
            </label>
          </div>
        ))}
      </div>
      <p className="-mt-2 text-xs text-ink-400">
        Ces informations ne quittent pas votre navigateur : elles servent
        uniquement à compléter le bloc ci-dessous. La borne se connectera à un
        réseau configuré disponible.
      </p>

      <BlocCommandes
        lignes={lignes}
        titre="À coller dans le moniteur série de la borne"
      >
        {!complet && (
          <p className="mt-1.5 text-xs font-medium text-gold-700">
            Renseignez le WiFi ci-dessus, ou remplacez les deux valeurs en
            majuscules avant de coller. Chaque réseau secondaire doit avoir son
            SSID et son mot de passe.
          </p>
        )}
      </BlocCommandes>

      <ol className="space-y-1.5 rounded-2xl bg-brand-50 p-3 text-xs text-ink-600">
        <li>
          <strong className="text-ink-800">1.</strong> Branchez la borne en USB
          et ouvrez le moniteur série à 115200 bauds.
        </li>
        <li>
          <strong className="text-ink-800">2.</strong> Collez le bloc, ligne par
          ligne ou d’un coup.
        </li>
        <li>
          <strong className="text-ink-800">3.</strong> Au redémarrage, vérifiez
          la ligne <code className="font-mono">[identite] etablissement={code}</code>{" "}
          — si un autre code apparaît, n’allez pas plus loin.
        </li>
        <li>
          <strong className="text-ink-800">4.</strong> Relevez{" "}
          <code className="font-mono">[ble] adresse=…</code> et déclarez-la dans
          l’onglet « Bornes (BLE) » : un pointage venu d’une adresse non
          déclarée est <strong>rejeté définitivement</strong>, pas réessayé.
        </li>
      </ol>
    </div>
  );
}
