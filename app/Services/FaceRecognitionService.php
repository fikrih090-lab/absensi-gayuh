<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class FaceRecognitionService
{
    public const int DESCRIPTOR_LENGTH = 128;

    public const int MAX_ENROLLED_SAMPLES = 3;

    public const float MATCH_PASS_THRESHOLD = 0.56;

    public const float MATCH_FLAG_THRESHOLD = 0.65;

    public const float ENROLLMENT_CONSISTENCY_MAX_DISTANCE = 0.62;

    /**
     * Validate and normalize a single 128-dimensional face descriptor vector.
     *
     * @return list<float>
     *
     * @throws ValidationException
     */
    public function normalizeDescriptor(mixed $raw, string $field = 'face_descriptor'): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        if (! is_array($raw) || count($raw) !== self::DESCRIPTOR_LENGTH) {
            throw ValidationException::withMessages([
                $field => 'Data vektor wajah tidak valid (harus 128 dimensi). Ulangi pemindaian wajah.',
            ]);
        }

        $normalized = [];
        $sumSq = 0.0;

        foreach (array_values($raw) as $value) {
            if (! is_numeric($value)) {
                throw ValidationException::withMessages([
                    $field => 'Data vektor wajah mengandung nilai tidak valid. Ulangi pemindaian wajah.',
                ]);
            }

            $floatVal = (float) $value;
            if (! is_finite($floatVal) || abs($floatVal) > 10.0) {
                throw ValidationException::withMessages([
                    $field => 'Nilai vektor wajah berada di luar batas wajar. Ulangi pemindaian wajah.',
                ]);
            }

            $rounded = round($floatVal, 5);
            $normalized[] = $rounded;
            $sumSq += $rounded * $rounded;
        }

        if ($sumSq < 0.01) {
            throw ValidationException::withMessages([
                $field => 'Data vektor wajah kosong. Pastikan wajah terlihat jelas di kamera.',
            ]);
        }

        return $normalized;
    }

    /**
     * Compute Euclidean distance between two 128-dimensional face descriptors.
     *
     * @param  list<float>  $a
     * @param  list<float>  $b
     */
    public function euclideanDistance(array $a, array $b): float
    {
        $sum = 0.0;
        for ($i = 0; $i < self::DESCRIPTOR_LENGTH; $i++) {
            $diff = ($a[$i] ?? 0.0) - ($b[$i] ?? 0.0);
            $sum += $diff * $diff;
        }

        return sqrt($sum);
    }

    /**
     * Return minimum Euclidean distance across all enrolled samples for a user.
     *
     * @param  list<float>  $probe
     * @param  list<list<float>>  $enrolled
     */
    public function bestDistance(array $probe, array $enrolled): float
    {
        $best = INF;

        foreach ($enrolled as $sample) {
            if (! is_array($sample) || count($sample) !== self::DESCRIPTOR_LENGTH) {
                continue;
            }
            $distance = $this->euclideanDistance($probe, $sample);
            if ($distance < $best) {
                $best = $distance;
            }
        }

        return $best;
    }

    /**
     * Enroll 1 to 3 face descriptor samples for a user (1-time lock; only Admin/HRD can reset).
     *
     * @param  array<int, mixed>  $rawDescriptors
     *
     * @throws ValidationException
     */
    public function enroll(User $user, array $rawDescriptors, ?User $actor = null): User
    {
        $isSelf = $actor === null || $actor->id === $user->id;
        if ($user->hasFaceEnrolled() && $isSelf) {
            throw ValidationException::withMessages([
                'descriptors' => 'Wajah Anda sudah terdaftar dan terkunci. Hubungi Admin atau HRD jika perlu reset data wajah.',
            ]);
        }

        $sliced = array_slice(array_values($rawDescriptors), 0, self::MAX_ENROLLED_SAMPLES);
        if ($sliced === []) {
            throw ValidationException::withMessages([
                'descriptors' => 'Minimal 1 sampel wajah diperlukan untuk pendaftaran wajah.',
            ]);
        }

        $cleanSamples = [];
        foreach ($sliced as $raw) {
            $cleanSamples[] = $this->normalizeDescriptor($raw, 'descriptors');
        }

        // Reject mixed-person enrollment attempts (all samples must belong to the same person).
        $anchor = $cleanSamples[0];
        for ($i = 1; $i < count($cleanSamples); $i++) {
            $distance = $this->euclideanDistance($anchor, $cleanSamples[$i]);
            if ($distance > self::ENROLLMENT_CONSISTENCY_MAX_DISTANCE) {
                throw ValidationException::withMessages([
                    'descriptors' => 'Sampel wajah yang diambil tidak konsisten (seperti wajah berbeda). Ulangi pendaftaran wajah Anda sendiri.',
                ]);
            }
        }

        $user->forceFill([
            'face_descriptors' => $cleanSamples,
            'face_enrolled_at' => now(),
            'face_enrolled_by' => $actor?->id ?? $user->id,
        ])->save();

        return $user->refresh();
    }

    public function reset(User $target): User
    {
        $target->forceFill([
            'face_descriptors' => null,
            'face_enrolled_at' => null,
            'face_enrolled_by' => null,
        ])->save();

        return $target->refresh();
    }

    /**
     * Verify a live probe descriptor against the user's enrolled face descriptors.
     *
     * @return array{matched: bool, distance: ?float, flagged: bool, reason: ?string}
     *
     * @throws ValidationException
     */
    public function verifyProbeForUser(User $user, mixed $rawProbeDescriptor, ?string $livenessStatus): array
    {
        if (! $user->hasFaceEnrolled()) {
            return [
                'matched' => true,
                'distance' => null,
                'flagged' => false,
                'reason' => null,
            ];
        }

        // Legacy/fallback devices without ML support pass through and rely on the existing HRD fallback flag.
        if ($livenessStatus === 'fallback') {
            return [
                'matched' => false,
                'distance' => null,
                'flagged' => false,
                'reason' => null,
            ];
        }

        $hasProbe = $rawProbeDescriptor !== null && $rawProbeDescriptor !== '' && $rawProbeDescriptor !== [];
        if (! $hasProbe) {
            if ($livenessStatus === 'verified') {
                throw ValidationException::withMessages([
                    'photo' => 'Pencocokan wajah terdaftar belum selesai. Arahkan wajah Anda ke kamera lalu coba lagi.',
                ]);
            }

            return [
                'matched' => true,
                'distance' => null,
                'flagged' => false,
                'reason' => null,
            ];
        }

        $probe = $this->normalizeDescriptor($rawProbeDescriptor, 'photo');
        /** @var list<list<float>> $enrolled */
        $enrolled = $user->face_descriptors;
        $distance = $this->bestDistance($probe, $enrolled);

        if ($distance > self::MATCH_FLAG_THRESHOLD) {
            throw ValidationException::withMessages([
                'photo' => 'Wajah tidak cocok dengan data wajah terdaftar milik akun Anda. Pastikan Anda absen sendiri (bukan diwakilkan).',
            ]);
        }

        if ($distance > self::MATCH_PASS_THRESHOLD) {
            return [
                'matched' => true,
                'distance' => round($distance, 4),
                'flagged' => true,
                'reason' => sprintf(
                    'Kemiripan wajah di batas toleransi (jarak %.2f) - perlu cek foto manual',
                    $distance
                ),
            ];
        }

        return [
            'matched' => true,
            'distance' => round($distance, 4),
            'flagged' => false,
            'reason' => null,
        ];
    }
}
