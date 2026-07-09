<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationStatusChanged extends Notification
{
    use Queueable;

    public function __construct(
        public Application $application
    ) {}

    public function via(object $notifiable): array
    {
        return ['database']; // and 'mail' if email is configured
    }

    public function toMail(object $notifiable): MailMessage
    {
        $status = ucfirst($this->application->status->value);
        $jobTitle = $this->application->jobListing->title;

        return (new MailMessage)
                    ->subject("Application Status Update: {$jobTitle}")
                    ->line("Your application for {$jobTitle} has been updated.")
                    ->line("New Status: {$status}")
                    ->action('View Application', url('/api/v1/applications/' . $this->application->id))
                    ->line('Thank you for using our application!');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'job_listing_id' => $this->application->job_listing_id,
            'job_title'      => $this->application->jobListing->title,
            'status'         => $this->application->status->value,
            'message'        => "Your application for {$this->application->jobListing->title} is now {$this->application->status->value}.",
        ];
    }
}