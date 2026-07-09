<?php

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewApplicationReceived extends Notification
{
    use Queueable;

    public function __construct(
        public Application $application
    ) {}

    public function via(object $notifiable): array
    {
        return ['database']; // 'mail' could be added if email is setup
    }

    public function toMail(object $notifiable): MailMessage
    {
        $jobTitle = $this->application->jobListing->title;
        $applicantName = $this->application->user->name;

        return (new MailMessage)
                    ->subject("New Application for {$jobTitle}")
                    ->line("You have received a new application for the {$jobTitle} position.")
                    ->line("Applicant: {$applicantName}")
                    ->action('View Application', url('/api/v1/applications/' . $this->application->id))
                    ->line('Thank you for using our application!');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'application_id' => $this->application->id,
            'job_listing_id' => $this->application->job_listing_id,
            'job_title'      => $this->application->jobListing->title,
            'applicant_name' => $this->application->user->name,
            'message'        => "New application received for {$this->application->jobListing->title} from {$this->application->user->name}.",
        ];
    }
}