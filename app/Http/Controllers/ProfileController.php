<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use \App\Support\SiretValidator;
use App\Repositories\UserRepository;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use chillerlan\QRCode\Common\EccLevel;

class ProfileController extends Controller
{
    private UserRepository $userModel;

    public function __construct()
    {
        $this->userModel = new UserRepository();
    }

    /**
     * Affiche le profil de l'utilisateur connecté.
     */
    public function index()
    {

        $userId = $this->getCurrentUserId();
        $user   = $this->userModel->find($userId);

        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/dashboard');
            return;
        }

        $qrDataUri = null;
        if (!empty($user['account_number'])) {
            $scheme  = request()->getScheme();
            $host    = request()->getHttpHost() ?? 'localhost';
            $url     = $scheme . '://' . $host . '/login/pin?account=' . urlencode($user['account_number']);
            $options = new QROptions([
                'outputType'    => 'svg',
                'eccLevel'      => EccLevel::M,
                'addQuietzone'  => true,
                'quietzoneSize' => 4,
            ]);
            // render() retourne un data URI "data:image/svg+xml;base64,..." en v6
            $qrDataUri = (new QRCode($options))->render($url);
        }

        return $this->render('profile/index', [
            'title'     => 'Mon profil',
            'alertDefs'     => \App\Services\AlertService::ALERTS,
            'alertSettings' => \App\Services\AlertService::settingsFor((int) $userId),
            'user'      => $user,
            'qrDataUri' => $qrDataUri,
        ]);
    }

    /**
     * Traitement du changement de mot de passe.
     */
    public function updatePassword()
    {

        $userId = $this->getCurrentUserId();
        $data   = $this->getPostData(['current_password', 'new_password', 'confirm_password']);

        if (empty($data['current_password']) || empty($data['new_password']) || empty($data['confirm_password'])) {
            $this->setFlash('danger', 'Tous les champs sont requis.');
            $this->redirect('/profile');
            return;
        }

        if (strlen($data['new_password']) < 8) {
            $this->setFlash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères.');
            $this->redirect('/profile');
            return;
        }

        if ($data['new_password'] !== $data['confirm_password']) {
            $this->setFlash('danger', 'Les mots de passe ne correspondent pas.');
            $this->redirect('/profile');
            return;
        }

        $user = $this->userModel->find($userId);
        if (!$user || !password_verify($data['current_password'], $user['password'])) {
            $this->setFlash('danger', 'Mot de passe actuel incorrect.');
            $this->redirect('/profile');
            return;
        }

        $this->userModel->updatePassword($userId, $data['new_password']);

        $this->setFlash('success', 'Mot de passe mis à jour avec succès.');
        $this->redirect('/profile');
    }

    /**
     * Formulaire de saisie de la date de naissance (utilisateurs existants sans birth_date).
     */
    public function birthDateForm()
    {
        $this->rejectIfBirthDateKnown();

        return $this->render('profile/birth_date', [
            'title' => 'Date de naissance requise',
        ]);
    }

    /**
     * La date de naissance se saisit une seule fois : ensuite, seule la
     * modération peut la corriger (elle conditionne le statut mineur/majeur).
     */
    private function rejectIfBirthDateKnown(): void
    {
        $user = $this->userModel->find($this->getCurrentUserId());
        if (!empty($user['birth_date'])) {
            session()->put('birth_date_missing', false);
            $this->setFlash('warning', 'Votre date de naissance est déjà enregistrée. Pour la corriger, contactez la modération via le support.');
            $this->redirect('/profile');
        }
    }

    /**
     * Enregistre la date de naissance (POST).
     */
    public function saveBirthDate()
    {

        $this->rejectIfBirthDateKnown();

        $data      = $this->getPostData(['birth_date']);
        $birthDate = $data['birth_date'];

        // Validation : format Y-m-d
        $parsed = \DateTime::createFromFormat('Y-m-d', $birthDate);
        if (!$parsed || $parsed->format('Y-m-d') !== $birthDate) {
            $this->setFlash('danger', 'Format de date invalide.');
            $this->redirect('/profile/birth-date');
            return;
        }

        // Ne pas accepter une date future
        if ($parsed > new \DateTime()) {
            $this->setFlash('danger', 'La date de naissance ne peut pas être dans le futur.');
            $this->redirect('/profile/birth-date');
            return;
        }

        // Plafond à 120 ans
        if ($parsed < new \DateTime('-120 years')) {
            $this->setFlash('danger', 'Date de naissance invalide (plus de 120 ans).');
            $this->redirect('/profile/birth-date');
            return;
        }

        $userId = $this->getCurrentUserId();
        $this->userModel->updateBirthDate($userId, $birthDate);

        // Mettre à jour le drapeau en session
        session()->put('birth_date_missing', false);

        $this->setFlash('success', 'Date de naissance enregistrée.');
        $this->redirect('/dashboard');
    }

    // ---------------------------------------------------------------
    // Profil professionnel
    // ---------------------------------------------------------------

    /**
     * Formulaire d'activation du statut professionnel.
     */
    public function professionalForm()
    {

        $user = $this->userModel->find($this->getCurrentUserId());

        return $this->render('profile/professional', [
            'title' => 'Profil professionnel',
            'user'  => $user,
        ]);
    }

    /**
     * Traitement de l'activation du statut professionnel.
     */
    public function saveProfessional()
    {

        $userId = $this->getCurrentUserId();
        $data   = $this->getPostData(['company_name', 'siret']);

        $companyName = trim($data['company_name'] ?? '');
        $siret       = preg_replace('/\s+/', '', $data['siret'] ?? '');

        if ($companyName === '' || $siret === '') {
            $this->setFlash('danger', 'La raison sociale et le SIRET sont requis.');
            $this->redirect('/profile/professional');
            return;
        }

        if (mb_strlen($companyName) < 2 || mb_strlen($companyName) > 255) {
            $this->setFlash('danger', 'La raison sociale doit contenir entre 2 et 255 caractères.');
            $this->redirect('/profile/professional');
            return;
        }

        // Vérifier le format du SIRET (Luhn)
        if (!SiretValidator::isValidFormat($siret)) {
            $this->setFlash('danger', 'Le numéro SIRET est invalide (14 chiffres requis, vérification Luhn).');
            $this->redirect('/profile/professional');
            return;
        }

        // Vérifier le SIRET auprès de l'API gouvernementale
        $result = SiretValidator::verify($siret);
        if (!$result['valid']) {
            $this->setFlash('danger', $result['error'] ?? 'SIRET invalide.');
            $this->redirect('/profile/professional');
            return;
        }

        // Utiliser le nom officiel si disponible, sinon celui saisi
        $officialName = $result['company_name'] ?? $companyName;

        $this->userModel->setProfessional($userId, $officialName, $siret);

        $this->setFlash('success', 'Statut professionnel activé — Raison sociale : ' . $officialName);
        $this->redirect('/profile');
    }

    /**
     * Suppression du statut professionnel.
     */
    public function removeProfessional()
    {

        $userId = $this->getCurrentUserId();
        $this->userModel->removeProfessional($userId);

        $this->setFlash('success', 'Statut professionnel retiré.');
        $this->redirect('/profile');
    }

    /**
     * Vérification SIRET en AJAX.
     */
    public function verifySiret()
    {

        $siret = preg_replace('/\s+/', '', request()->query('siret') ?? '');

        if ($siret === '') {
            $this->json(['valid' => false, 'error' => 'SIRET requis.']);
            return;
        }

        $result = SiretValidator::verify($siret);
        $this->json($result);
    }

    // ---------------------------------------------------------------
    // Numéro de compte et code PIN
    // ---------------------------------------------------------------

    /**
     * Réinitialise (ou génère) le numéro de compte de l'utilisateur connecté.
     */
    public function resetAccountNumber()
    {

        $userId = $this->getCurrentUserId();
        $number = $this->userModel->resetAccountNumber($userId);

        $this->setFlash('success', 'Nouveau numéro de compte : ' . $number);
        $this->redirect('/profile');
    }

    /**
     * Définit ou modifie le code PIN à 6 chiffres.
     */
    public function savePin()
    {

        $userId = $this->getCurrentUserId();
        $user   = $this->userModel->find($userId);

        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/profile');
            return;
        }

        $data       = $this->getPostData(['current_pin', 'new_pin', 'confirm_pin']);
        $newPin     = $data['new_pin']     ?? '';
        $confirmPin = $data['confirm_pin'] ?? '';

        // Validation format PIN
        if (!preg_match('/^\d{6}$/', $newPin)) {
            $this->setFlash('danger', 'Le code PIN doit contenir exactement 6 chiffres.');
            $this->redirect('/profile');
            return;
        }

        if ($newPin !== $confirmPin) {
            $this->setFlash('danger', 'Les codes PIN ne correspondent pas.');
            $this->redirect('/profile');
            return;
        }

        // Si un PIN temporaire est actif, pas besoin de saisir l'ancien PIN
        $mustChange = !empty($user['pin_must_change']);

        // Si un PIN existe déjà ET qu'il n'est pas temporaire, vérifier l'ancien
        if (!empty($user['pin_hash']) && !$mustChange) {
            $currentPin = $data['current_pin'] ?? '';
            if (!password_verify($currentPin, $user['pin_hash'])) {
                $this->setFlash('danger', 'Code PIN actuel incorrect.');
                $this->redirect('/profile');
                return;
            }
        }

        $this->userModel->setPin($userId, $newPin);
        // setPin() réinitialise pin_must_change=0 automatiquement
        session()->put('pin_must_change', false);

        $this->setFlash('success', 'Code PIN mis à jour avec succès.');
        $this->redirect('/profile');
    }

    /**
     * Page de changement forcé du code PIN temporaire (GET).
     * Accessible depuis la connexion par PIN ou depuis le profil.
     */
    public function pinChangeForm()
    {

        $user = $this->userModel->find($this->getCurrentUserId());
        if (!$user) {
            $this->redirect('/dashboard');
            return;
        }

        return $this->render('profile/pin_change', [
            'title'      => 'Changer votre code PIN',
            'mustChange' => !empty($user['pin_must_change']),
        ]);
    }

    /**
     * Traitement du changement de PIN temporaire (POST).
     */
    public function pinChange()
    {

        $userId = $this->getCurrentUserId();
        $user   = $this->userModel->find($userId);
        if (!$user) {
            $this->redirect('/dashboard');
            return;
        }

        $data       = $this->getPostData(['new_pin', 'confirm_pin']);
        $newPin     = $data['new_pin']     ?? '';
        $confirmPin = $data['confirm_pin'] ?? '';

        if (!preg_match('/^\d{6}$/', $newPin)) {
            $this->setFlash('danger', 'Le code PIN doit contenir exactement 6 chiffres.');
            $this->redirect('/profile/pin/change');
            return;
        }

        if ($newPin !== $confirmPin) {
            $this->setFlash('danger', 'Les codes PIN ne correspondent pas.');
            $this->redirect('/profile/pin/change');
            return;
        }

        // Vérifier que le nouveau PIN diffère du code temporaire actuel
        if (!empty($user['pin_hash']) && password_verify($newPin, $user['pin_hash'])) {
            $this->setFlash('danger', 'Le nouveau code PIN doit être différent du code temporaire.');
            $this->redirect('/profile/pin/change');
            return;
        }

        $this->userModel->setPin($userId, $newPin);
        session()->put('pin_must_change', false);

        $this->setFlash('success', 'Votre nouveau code PIN a été enregistré. Connexion rétablie.');
        $this->redirect('/dashboard');
    }

    /**
     * Retourne un QR Code SVG pointant vers la page de connexion PIN
     * avec le numéro de compte pré-rempli en paramètre GET.
     */
    public function qrCode()
    {

        $userId = $this->getCurrentUserId();
        $user   = $this->userModel->find($userId);

        if (empty($user['account_number'])) {
            abort(404);
        }

        $scheme = request()->getScheme();
        $host   = request()->getHttpHost() ?? 'localhost';
        $url    = $scheme . '://' . $host . '/login/pin?account=' . urlencode($user['account_number']);

        $options = new QROptions([
            'outputType'    => 'svg',
            'eccLevel'      => EccLevel::M,
            'addQuietzone'  => true,
            'quietzoneSize' => 4,
        ]);

        // render() retourne un data URI "data:image/svg+xml;base64,..." en v6
        // On décode le base64 pour servir le SVG brut
        $dataUri = (new QRCode($options))->render($url);
        $base64  = substr($dataUri, strlen('data:image/svg+xml;base64,'));
        $svg     = base64_decode($base64);

        return response($svg, 200, [
            'Content-Type'  => 'image/svg+xml; charset=utf-8',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /**
     * Préférences d'alerte (canal application / e-mail, seuil).
     */
    public function saveAlerts()
    {
        $userId = (int) $this->getCurrentUserId();
        \App\Services\AlertService::save($userId, (array) request()->post('alerts', []));
        \App\Repositories\AuditLogRepository::log($userId, 'profile.alerts_update', []);
        $this->setFlash('success', 'Préférences d\'alerte enregistrées.');
        $this->redirect('/profile#alertes');
    }
}
