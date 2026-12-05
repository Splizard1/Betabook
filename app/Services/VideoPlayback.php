<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class VideoPlayback
{
    /** @return resource */
    public function makeSdr(string $source)
    {
        $file = tmpfile();
        if ($file === false) {
            throw new RuntimeException('Unable to create temporary video file.');
        }

        // Tone mapping operates in linear light before encoding a standard-range video.
        // Fixes HDR videos that are too exposed when played back on SDR displays.
        $filters = implode(',', [
            "scale=w='min(1920,iw)':h='min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2",
            'zscale=transfer=linear:npl=100',
            'format=gbrpf32le',
            'zscale=primaries=bt709',
            'tonemap=hable',
            'zscale=transfer=bt709:matrix=bt709:range=limited',
            'format=yuv420p',
        ]);

        try {
            $result = Process::timeout(120)->run([
                'ffmpeg',
                '-nostdin',
                '-v',
                'error',
                '-y',
                '-protocol_whitelist',
                'file,pipe',
                '-threads',
                '2',
                '-filter_threads',
                '2',
                '-i',
                $source,
                '-map',
                '0:v:0',
                '-map',
                '0:a:0?',
                '-vf',
                $filters,
                '-c:v',
                'libx264',
                '-preset',
                'veryfast',
                '-crf',
                '20',
                '-threads',
                '2',
                '-c:a',
                'aac',
                '-b:a',
                '128k',
                '-map_metadata',
                '-1',
                '-movflags',
                '+faststart',
                '-f',
                'mp4',
                stream_get_meta_data($file)['uri'],
            ]);

            if ($result->successful() && fstat($file)['size'] > 0) {
                return $file;
            }
        } catch (ProcessTimedOutException) {
            // Use the same validation response when times out.
        }

        fclose($file);

        throw ValidationException::withMessages([
            'video' => 'This HDR video could not be prepared for playback. Try exporting it in SDR and uploading it again.',
        ]);
    }
}
