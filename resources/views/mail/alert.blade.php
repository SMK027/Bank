<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"></head>
<body style="font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h2 style="color: #3b5bdb;">{{ $alertTitle }}</h2>
    <p>Bonjour {{ $toName }},</p>
    <p style="white-space: pre-line;">{{ $alertBody }}</p>
    @if ($link)
        <p style="margin: 28px 0;">
            <a href="{{ $link }}" style="background-color: #3b5bdb; color: #fff; padding: 12px 24px; text-decoration: none; border-radius: 6px;">Voir dans BankApp</a>
        </p>
    @endif
    <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
    <p style="color: #999; font-size: 12px;">Vous recevez cet e-mail car cette alerte est activée dans votre profil BankApp (Profil → Alertes).</p>
</body>
</html>
