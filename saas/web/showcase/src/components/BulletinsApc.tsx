import { Reveal } from './Reveal';
import { MobileCarousel } from './MobileCarousel';
import {
  Award,
  Building2,
  ClipboardList,
  Gavel,
  GraduationCap,
  ListOrdered,
} from 'lucide-react';

const BULLETINS = [
  {
    icon: GraduationCap,
    title: 'Bulletins de compétences (APC)',
    desc: 'Le calcul suit l’approche par compétences : moyenne des UEA et épreuve intégratrice par module, note finale sur 100, mention, crédits capitalisés et compétences validées. Tout est figé au calcul, l’impression ne fait que mettre en forme.',
    color: 'from-brand-500 to-brand-600',
  },
  {
    icon: Gavel,
    title: 'Conseil de classe & procès-verbal',
    desc: 'La décision (Succès, Échec, Remédiation) se coche automatiquement d’après la moyenne, le conseil garde la main. Le procès-verbal officiel se génère en PDF et en Word éditable, statistiques et classement inclus.',
    color: 'from-cyan-500 to-cyan-600',
  },
  {
    icon: ListOrdered,
    title: 'Classement par mérite',
    desc: 'Chaque élève est classé selon sa moyenne, avec son rang, sa position par rapport au groupe et les moyennes de la classe. Les bulletins s’impriment dans l’ordre du mérite, du premier au dernier.',
    color: 'from-audit-500 to-audit-600',
  },
  {
    icon: Award,
    title: 'Tableau d’honneur & distinctions',
    desc: 'Félicitations, Encouragements et Tableau d’honneur sur des seuils paramétrables par établissement, avec plafond d’absences. Palmarès de l’établissement et certificats individuels se génèrent en un clic.',
    color: 'from-brand-500 to-cyan-500',
  },
  {
    icon: ClipboardList,
    title: 'Absences élèves & sanctions',
    desc: 'Saisie des heures d’absences par élève, sanctions attribuées par intervalles d’heures non justifiées, et bloc conduite reporté sur le bulletin. Les modules à remédier (note sous le seuil) sont mis en évidence.',
    color: 'from-cyan-500 to-audit-500',
  },
  {
    icon: Building2,
    title: 'Multi-établissement',
    desc: 'Chaque établissement a sa propre base, son en-tête, son barème et ses réglages. Les accréditations ouvrent à chacun exactement son périmètre — direction, censeurs, conception technique — sans voir les données des autres.',
    color: 'from-audit-500 to-brand-500',
  },
];

export function BulletinsApc() {
  return (
    <section id="bulletins" className="relative py-20 md:py-28 overflow-hidden">
      <div className="absolute inset-0 bg-dots opacity-40 pointer-events-none" />
      <div className="relative max-w-7xl mx-auto px-4 md:px-6">
        <Reveal className="mb-14 text-center max-w-2xl mx-auto">
          <div className="inline-block px-3 py-1 rounded-full bg-brand-50 text-brand-700 text-xs font-semibold mb-3">
            Bulletins de compétences
          </div>
          <h2 className="text-3xl md:text-4xl font-bold text-ink-900 tracking-tight mb-3">
            Les bulletins et le conseil de classe, de bout en bout
          </h2>
          <p className="text-ink-500 text-base leading-relaxed">
            De la saisie des notes au procès-verbal signé, Auditron couvre toute
            la chaîne du bulletin de compétences — calcul APC, conseil de classe,
            classement, distinctions et décisions.
          </p>
        </Reveal>

        <MobileCarousel
          label="Bulletins et conseil de classe"
          desktopClassName="grid sm:grid-cols-2 lg:grid-cols-3 gap-5"
        >
          {BULLETINS.map((f, i) => (
            <Reveal key={f.title} delay={(i % 3) * 80}>
              <div className="group relative h-full p-6 rounded-2xl bg-white border border-ink-200 hover:border-brand-300 hover:shadow-xl hover:shadow-brand-500/5 transition-all duration-300 hover:-translate-y-1">
                <div className={`w-12 h-12 rounded-xl bg-gradient-to-br ${f.color} flex items-center justify-center mb-4 group-hover:scale-110 transition-transform`}>
                  <f.icon size={24} strokeWidth={1.8} className="text-white" aria-hidden="true" />
                </div>
                <h3 className="font-bold text-ink-900 mb-2">{f.title}</h3>
                <p className="text-sm text-ink-500 leading-relaxed">{f.desc}</p>
              </div>
            </Reveal>
          ))}
        </MobileCarousel>
      </div>
    </section>
  );
}
