import { BrowserRouter, Navigate, Route, Routes } from "react-router-dom";
import ProtectedRoute from "./components/ProtectedRoute";
import RoutePlateforme from "./components/RoutePlateforme";
import { AuthProvider } from "./context/AuthContext";
import { PlatformAuthProvider } from "./context/PlatformAuthContext";
import { TenantProvider } from "./context/TenantContext";
import { TachesProvider } from "./context/TachesContext";
import AppLayout from "./layouts/AppLayout";
import PlateformeLayout from "./layouts/PlateformeLayout";
import AlertesPage from "./pages/AlertesPage";
import AbsencesPage from "./pages/AbsencesPage";
import AppareilsPage from "./pages/AppareilsPage";
import AppelPage from "./pages/AppelPage";
import AssiduitePersonnelPage from "./pages/AssiduitePersonnelPage";
import AttributionsPage from "./pages/AttributionsPage";
import CahierTextePage from "./pages/CahierTextePage";
import ClassesPage from "./pages/ClassesPage";
import ConfigurationPage from "./pages/ConfigurationPage";
import ConseilUnifiePage from "./pages/ConseilUnifiePage";
import DashboardPage from "./pages/DashboardPage";
import DisciplinesPage from "./pages/DisciplinesPage";
import DisciplineStatsPage from "./pages/DisciplineStatsPage";
import StatsPedagogiePage from "./pages/StatsPedagogiePage";
import StatsResultatsPage from "./pages/StatsResultatsPage";
import StatsPalmaresPage from "./pages/StatsPalmaresPage";
import ElevesPage from "./pages/ElevesPage";
import EffectifsPage from "./pages/EffectifsPage";
import PyramideAgesPage from "./pages/PyramideAgesPage";
import TransfertsPage from "./pages/TransfertsPage";
import ProfilsElevesPage from "./pages/ProfilsElevesPage";
import MatriculesNationauxPage from "./pages/MatriculesNationauxPage";
import CertificatsScolaritePage from "./pages/CertificatsScolaritePage";
import PhotosPage from "./pages/PhotosPage";
import CartesScolairesPage from "./pages/CartesScolairesPage";
import CandidatsLibresPage from "./pages/CandidatsLibresPage";
import EnseignantNotesPage from "./pages/EnseignantNotesPage";
import EmploisPage from "./pages/EmploisPage";
import FicheProgressionPage from "./pages/FicheProgressionPage";
import FirmwaresPage from "./pages/FirmwaresPage";
import LoginPage from "./pages/LoginPage";
import MaquettePage from "./pages/MaquettePage";
import MatieresClassePage from "./pages/MatieresClassePage";
import MoniteurBornesPage from "./pages/MoniteurBornesPage";
import SaisieNotesPage from "./pages/SaisieNotesPage";
import PersonnelPage from "./pages/PersonnelPage";
import ProfilPage from "./pages/ProfilPage";
import ReferentielPage from "./pages/ReferentielPage";
import SignalementsPage from "./pages/SignalementsPage";
import StructurePage from "./pages/StructurePage";
import SurveillancePage from "./pages/SurveillancePage";
import ConnexionPlateformePage from "./pages/plateforme/ConnexionPage";
import EtablissementsPage from "./pages/plateforme/EtablissementsPage";
import FacturationPage from "./pages/plateforme/FacturationPage";
import PresencesPlateformePage from "./pages/plateforme/PresencesPage";
import UtilisateursPlateformePage from "./pages/plateforme/UtilisateursPage";
import AuditPlateformePage from "./pages/plateforme/AuditPage";
import TableauDeBordPlateformePage from "./pages/plateforme/TableauDeBordPage";
import TeacherPortalPage from "./pages/TeacherPortalPage";
import ValidationPage from "./pages/ValidationPage";

export default function App() {
  return (
    <BrowserRouter>
      {/*
        Deux mondes dans un seul portail :

        - `/plateforme/*` : l'espace de l'éditeur, sur la base centrale ;
        - tout le reste : l'espace d'un établissement, désigné par le code
          mémorisé dans TenantProvider et envoyé en en-tête `X-Tenant`.

        TenantProvider englobe AuthProvider parce que la session dépend de
        l'établissement : un jeton n'a de sens que dans la base où il a été
        émis.
      */}
      <TenantProvider>
      <PlatformAuthProvider>
      <AuthProvider>
      <TachesProvider>
        <Routes>
          <Route path="/login" element={<LoginPage />} />

          <Route path="/plateforme/connexion" element={<ConnexionPlateformePage />} />
          <Route
            path="/plateforme"
            element={
              <RoutePlateforme>
                <PlateformeLayout />
              </RoutePlateforme>
            }
          >
            <Route index element={<TableauDeBordPlateformePage />} />
            <Route path="etablissements" element={<EtablissementsPage />} />
            <Route path="presences" element={<PresencesPlateformePage />} />
            <Route path="facturation" element={<FacturationPage />} />
            <Route path="equipe" element={<UtilisateursPlateformePage />} />
            <Route path="journal-audit" element={<AuditPlateformePage />} />
          </Route>
          <Route
            path="/enseignant"
            element={
              <ProtectedRoute role="enseignant">
                <TeacherPortalPage />
              </ProtectedRoute>
            }
          />
          <Route
            path="/enseignant/notes"
            element={
              <ProtectedRoute role="enseignant">
                <EnseignantNotesPage />
              </ProtectedRoute>
            }
          />

          <Route
            element={
              <ProtectedRoute>
                <AppLayout />
              </ProtectedRoute>
            }
          >
            <Route path="/" element={<DashboardPage />} />
            <Route path="/personnel" element={<PersonnelPage />} />
            <Route path="/classes" element={<ClassesPage />} />
            <Route path="/classes/:id/maquette" element={<MaquettePage />} />
            <Route path="/classes/:id/matieres" element={<MatieresClassePage />} />
            <Route path="/eleves" element={<ElevesPage />} />
            <Route path="/eleves/classe/:classeId" element={<ElevesPage />} />
            <Route path="/effectifs" element={<EffectifsPage />} />
            <Route path="/pyramide-ages" element={<PyramideAgesPage />} />
            <Route path="/transferts" element={<TransfertsPage />} />
            <Route path="/profils-eleves" element={<ProfilsElevesPage />} />
            <Route path="/matricules-nationaux" element={<MatriculesNationauxPage />} />
            <Route path="/certificats-scolarite" element={<CertificatsScolaritePage />} />
            <Route path="/photos" element={<PhotosPage />} />
            <Route path="/photos/classe/:classeId" element={<PhotosPage />} />
            <Route path="/cartes-scolaires" element={<CartesScolairesPage />} />
            <Route path="/candidats-libres" element={<CandidatsLibresPage />} />
            <Route path="/attributions" element={<AttributionsPage />} />
            <Route path="/notes" element={<SaisieNotesPage />} />
            <Route path="/absences" element={<AbsencesPage />} />
            <Route path="/appel" element={<AppelPage />} />
            <Route path="/conseil" element={<ConseilUnifiePage />} />
            <Route path="/disciplines" element={<DisciplinesPage />} />
            <Route path="/disciplines/:id" element={<DisciplineStatsPage />} />
            <Route path="/structure" element={<StructurePage />} />
            <Route path="/referentiel" element={<ReferentielPage />} />
            <Route path="/emplois" element={<EmploisPage />} />
            <Route path="/assiduite-personnel" element={<AssiduitePersonnelPage />} />
            {/* Anciennes URL conservées : elles redirigent vers le bon onglet. */}
            <Route path="/retards" element={<Navigate to="/assiduite-personnel?onglet=retards" replace />} />
            <Route path="/ponctualite" element={<Navigate to="/assiduite-personnel?onglet=ponctualite" replace />} />
            <Route path="/assiduite" element={<Navigate to="/assiduite-personnel?onglet=assiduite" replace />} />
            <Route path="/validation" element={<ValidationPage />} />
            <Route path="/surveillance" element={<SurveillancePage />} />
            <Route path="/signalements" element={<SignalementsPage />} />
            <Route path="/alertes" element={<AlertesPage />} />
            <Route path="/cahier-texte" element={<CahierTextePage />} />
            <Route
              path="/fiche-progression"
              element={<FicheProgressionPage />}
            />
            <Route path="/stats-pedagogie" element={<StatsPedagogiePage />} />
            <Route path="/stats-resultats" element={<StatsResultatsPage />} />
            <Route path="/stats-palmares" element={<StatsPalmaresPage />} />
            <Route path="/appareils" element={<AppareilsPage />} />
            <Route path="/moniteur-bornes" element={<MoniteurBornesPage />} />
            <Route path="/firmwares" element={<FirmwaresPage />} />
            <Route path="/configuration" element={<ConfigurationPage />} />
            {/* Écrans devenus des onglets de Configuration : anciennes URL conservées. */}
            {["accreditations", "utilisateurs", "sanctions", "feries", "journal-audit"].map((onglet) => (
              <Route
                key={onglet}
                path={`/${onglet}`}
                element={<Navigate to={`/configuration?onglet=${onglet}`} replace />}
              />
            ))}
            <Route path="/profil" element={<ProfilPage />} />
          </Route>
        </Routes>
      </TachesProvider>
      </AuthProvider>
      </PlatformAuthProvider>
      </TenantProvider>
    </BrowserRouter>
  );
}
