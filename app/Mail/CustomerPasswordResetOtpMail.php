<?php

namespace App\Mail;

use App\Models\Client;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerPasswordResetOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public Client $client;
    public string $otp;

    /**
     * Create a new message instance.
     */
    public function __construct(Client $client, string $otp)
    {
        $this->client = $client;
        $this->otp = $otp;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Kode OTP Reset Password - Portal Pelanggan Setia Naumil Store',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.customer_password_reset_otp',
            with: [
                'client' => $this->client,
                'otp' => $this->otp,
            ],
        );
    }
}
