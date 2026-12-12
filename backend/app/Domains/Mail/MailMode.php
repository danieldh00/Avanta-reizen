<?php

namespace App\Domains\Mail;

/**
 * How the app sends mail: SMTP with a login, or an Exchange Online connector that trusts the server's WAN-IP (no login).
 */
enum MailMode: string
{
    case Smtp = 'smtp';
    case Connector = 'connector';
}
