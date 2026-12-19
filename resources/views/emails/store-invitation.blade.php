<x-mail::message>
# Vous êtes invité(e) à rejoindre {{ $storeName }}

Vous avez été invité(e) à rejoindre cette boutique sur Vendora avec le rôle **{{ $roleLabel }}**.

<x-mail::button :url="$acceptUrl">
Accepter l’invitation
</x-mail::button>

Ce lien expire dans 7 jours. Si vous ne vous attendiez pas à recevoir cette invitation, vous pouvez ignorer ce message.

Merci,<br>
L’équipe Vendora
</x-mail::message>
