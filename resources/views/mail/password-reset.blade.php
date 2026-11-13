<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #2563eb;">BankApp — Réinitialisation de mot de passe</h2>
    <p>Bonjour{{ $toName !== '' ? ' ' . $toName : '' }},</p>
    <p>Nous avons reçu une demande de réinitialisation du mot de passe associé à votre compte.</p>
    <p>Cliquez sur le bouton ci-dessous pour choisir un nouveau mot de passe :</p>
    <p style="text-align: center; margin: 30px 0;">
        <a href="{{ $resetUrl }}"
           style="background-color: #2563eb; color: #fff; padding: 12px 28px;
                  text-decoration: none; border-radius: 6px; font-size: 16px;">
            Réinitialiser mon mot de passe
        </a>
    </p>
    <p style="color: #666; font-size: 13px;">
        Ce lien est valable <strong>{{ $expiry }}</strong> et ne peut être utilisé qu'une seule fois.<br>
        Si vous n'êtes pas à l'origine de cette demande, ignorez simplement ce message.
    </p>
    <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
    <p style="color: #999; font-size: 12px;">
        Si le bouton ne fonctionne pas, copiez ce lien dans votre navigateur :<br>
        <a href="{{ $resetUrl }}" style="color: #2563eb;">{{ $resetUrl }}</a>
    </p>
</body>
</html>
