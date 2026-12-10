<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerGoogleLoginOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public Client $client;
    public string $otp;
    public bool $embedLogo;

    public function __construct(Client $client, string $otp, bool $embedLogo = true)
    {
        $this->client = $client;
        $this->otp = $otp;
        $this->embedLogo = $embedLogo;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kode OTP Verifikasi Masuk Google - Naumil Store',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.customer_google_login_otp',
            with: [
                'client' => $this->client,
                'otp' => $this->otp,
                'embedLogo' => $this->embedLogo,
            ],
        );
    }
}
