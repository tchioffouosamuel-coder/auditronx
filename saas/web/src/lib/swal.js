import Swal from 'sweetalert2'

// Instance partagée, stylée aux couleurs de la marque (cf. index.css) plutôt
// que le thème par défaut de SweetAlert2 — remplace les window.confirm/alert
// natifs (moches et non personnalisables) dans tout le backoffice.
const swal = Swal.mixin({
  // Couleurs de la charte (cf. index.css).
  confirmButtonColor: '#097551', // --color-brand-700 (vert Auditron)
  cancelButtonColor: '#9fa9a4', // --color-ink-300
  buttonsStyling: true,
})

/** Remplace `window.confirm(message)` : renvoie true/false. */
export async function confirmAction(message, { title = 'Confirmer', confirmText = 'Confirmer' } = {}) {
  const result = await swal.fire({
    title,
    text: message,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonText: confirmText,
    cancelButtonText: 'Annuler',
    reverseButtons: true,
  })
  return result.isConfirmed
}

/** Remplace `window.alert(message)` : simple message informatif/erreur. */
export function notify(message, { title = '', icon = 'info' } = {}) {
  return swal.fire({ title, text: message, icon, confirmButtonText: 'OK' })
}

/**
 * Notification brève, non bloquante (coin haut-droit) : pour signaler la fin
 * d'une action sans interrompre ce que fait l'utilisateur (ex. un export
 * terminé pendant qu'il travaille ailleurs).
 */
export function toast(message, { icon = 'success', timer = 4000 } = {}) {
  return swal.fire({
    toast: true,
    position: 'top-end',
    icon,
    title: message,
    showConfirmButton: false,
    timer,
    timerProgressBar: true,
  })
}

export default swal
