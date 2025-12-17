<?php

namespace App\Http\Controllers;

use App\Services\TelegramReplyService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class TelegramReplyController extends Controller
{
    public function __construct(private TelegramReplyService $service)
    {
    }

    public function send(Request $request)
    {
        $baseRules = [
            'chat_id' => ['required', 'string'],
            'type' => ['required', 'in:text,photo,document,animation,contact,location,poll'],
        ];

        $extraRules = match ($request->input('type')) {
            'photo' => [
                'photo_file' => ['nullable', 'string', 'required_without:photo_upload'],
                'photo_upload' => ['nullable', 'file', 'required_without:photo_file', 'max:10240'],
                'photo_caption' => ['nullable', 'string', 'max:1024'],
            ],
            'document' => [
                'document_file' => ['nullable', 'string', 'required_without:document_upload'],
                'document_upload' => ['nullable', 'file', 'required_without:document_file', 'max:20480'],
                'document_filename' => ['nullable', 'string', 'max:255'],
                'document_caption' => ['nullable', 'string', 'max:1024'],
            ],
            'animation' => [
                'animation_file' => ['nullable', 'string', 'required_without:animation_upload'],
                'animation_upload' => ['nullable', 'file', 'required_without:animation_file', 'max:20480'],
                'animation_caption' => ['nullable', 'string', 'max:1024'],
            ],
            'contact' => [
                'phone' => ['required', 'string'],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['nullable', 'string', 'max:255'],
            ],
            'location' => [
                'latitude' => ['required', 'string'],
                'longitude' => ['required', 'string'],
            ],
            'poll' => [
                'question' => ['required', 'string', 'max:255'],
                'choices' => ['required', 'string'],
            ],
            default => [
                'message' => ['required', 'string', 'max:4096'],
            ],
        };

        $validated = $request->validate(array_merge($baseRules, $extraRules));

        try {
            $this->service->send($validated, $request);
        } catch (ValidationException $e) {
            throw $e;
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Message sent');
    }
}
