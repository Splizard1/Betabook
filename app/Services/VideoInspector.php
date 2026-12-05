<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

class VideoInspector
{
    /** @return array{duration: float, is_hdr: bool} */
    public function inspect(string $path): array
    {
        try {
            $result = Process::timeout(10)->run([
                'ffprobe',
                '-v', 'error',
                '-protocol_whitelist', 'file,pipe',
                '-select_streams', 'v:0',
                '-show_entries', 'format=duration:stream=codec_type,duration,color_transfer:stream_disposition=attached_pic',
                '-of', 'json',
                $path,
            ]);
        } catch (ProcessTimedOutException) {
            throw ValidationException::withMessages([
                'video' => 'This video could not be inspected. Please try a different file.',
            ]);
        }

        $details = json_decode($result->output(), true);
        $stream = $details['streams'][0] ?? null;

        if ($result->failed() || ! is_array($stream) ||
            ($stream['codec_type'] ?? null) !== 'video' ||
            (int) ($stream['disposition']['attached_pic'] ?? 0) !== 0) {
            throw ValidationException::withMessages([
                'video' => 'Upload a readable MP4 or WebM video with a video track.',
            ]);
        }

        $durations = array_filter([
            $details['format']['duration'] ?? null,
            $stream['duration'] ?? null,
        ], fn ($value) => is_numeric($value) && is_finite((float) $value) && (float) $value > 0);

        if ($durations === []) {
            throw ValidationException::withMessages([
                'video' => 'The duration of this video could not be determined.',
            ]);
        }

        $duration = max(array_map('floatval', $durations));

        if ($duration > 60) {
            throw ValidationException::withMessages([
                'video' => 'Videos must be 60 seconds or shorter.',
            ]);
        }

        return [
            'duration' => $duration,
            'is_hdr' => in_array($stream['color_transfer'] ?? null, ['arib-std-b67', 'smpte2084'], true),
        ];
    }
}
