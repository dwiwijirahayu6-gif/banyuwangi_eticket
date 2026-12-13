<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\TenantPaymentSetting;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;
use Zxing\QrReader;

final class TenantPaymentSettingController extends Controller
{
    use AuthorizesRequests;

    public function edit(Tenant $tenant): View
    {
        $this->authorize('manageTenantSettings', $tenant);

        return view('payments::tenant.payment-setting', [
            'tenant' => $tenant,
            'setting' => $tenant->paymentSetting()->first(),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('manageTenantSettings', $tenant);

        $data = $request->validate([
            'merchant_name' => ['nullable', 'string', 'max:150'],
            'nmid' => ['nullable', 'string', 'max:30'],
            'qris_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'qris_payload' => ['nullable', 'string', 'min:20', 'max:4096'],
        ], [
            'qris_image.image' => 'File harus berupa gambar.',
            'qris_image.mimes' => 'Format gambar yang didukung adalah JPG, PNG, atau WebP.',
            'qris_image.max' => 'Ukuran gambar maksimal 5 MB.',
        ]);

        $existing = TenantPaymentSetting::query()
            ->where('tenant_id', $tenant->id)
            ->first();

        $payload = filled($data['qris_payload'] ?? null)
            ? trim($data['qris_payload'])
            : null;

        $imagePath = $existing?->qris_image_path;
        $imageOriginalName = $existing?->qris_image_original_name;

        if ($request->hasFile('qris_image')) {
            $image = $request->file('qris_image');
            $decoded = $this->decodeQrisImage($image->getRealPath());

            if (! is_string($decoded) || ! str_starts_with(trim($decoded), '000201')) {
                return back()->withInput()->withErrors([
                    'qris_image' => 'QRIS tidak terbaca pada gambar. Pastikan QRIS utuh, tidak blur, dan pencahayaan cukup.',
                ]);
            }

            $payload = trim($decoded);
            $directory = 'tenant-qris/'.$tenant->id;
            $extension = strtolower($image->extension() ?: 'png');
            $filename = 'qris-'.Str::uuid().'.'.$extension;
            $newImagePath = $image->storeAs($directory, $filename, 'public');

            if (! $newImagePath) {
                return back()->withInput()->withErrors([
                    'qris_image' => 'Gambar QRIS gagal disimpan.',
                ]);
            }

            if ($imagePath) {
                Storage::disk('public')->delete($imagePath);
            }

            $imagePath = $newImagePath;
            $imageOriginalName = $image->getClientOriginalName();
        }

        if (! $payload) {
            return back()->withInput()->withErrors([
                'qris_image' => 'Unggah foto QRIS atau tempel payload QRIS sebagai cadangan.',
            ]);
        }

        if (! str_starts_with($payload, '000201')) {
            return back()->withInput()->withErrors([
                'qris_payload' => 'Payload QRIS tidak valid. Payload harus dimulai dengan format EMVCo 000201.',
            ]);
        }

        $setting = $existing ?: new TenantPaymentSetting(['tenant_id' => $tenant->id]);

        $setting->fill([
            'merchant_name' => trim($data['merchant_name'] ?? '') ?: ($existing?->merchant_name ?? 'BANYUWUWANGI E-TICKET'),
            'nmid' => trim($data['nmid'] ?? '') ?: ($existing?->nmid ?? 'ID1026661980718'),
            'qris_payload' => $payload,
            'qris_image_path' => $imagePath,
            'qris_image_original_name' => $imageOriginalName,
            'mode' => 'static',
            'status' => 'active',
            'verification_note' => null,
            'verified_by_user_id' => null,
            'verified_at' => null,
        ]);
        $setting->save();

        return redirect()->route('tenant.payment-setting.edit', [
            'tenant' => $tenant->code,
        ])->with('success', 'QRIS berhasil disimpan dan langsung aktif untuk pembayaran.');
    }

    private function decodeQrisImage(string $path): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));
        if (! $source instanceof \GdImage) {
            return null;
        }

        try {
            $originalWidth = imagesx($source);
            $originalHeight = imagesy($source);
            $targetWidth = min($originalWidth, 900);
            $targetHeight = (int) round(
                $originalHeight * ($targetWidth / max($originalWidth, 1)),
            );

            if ($targetWidth === $originalWidth && $targetHeight === $originalHeight) {
                $resized = $source;
                $ownsResized = false;
            } else {
                $resized = imagecreatetruecolor($targetWidth, $targetHeight);
                $ownsResized = true;
                imagecopyresampled(
                    $resized,
                    $source,
                    0,
                    0,
                    0,
                    0,
                    $targetWidth,
                    $targetHeight,
                    $originalWidth,
                    $originalHeight,
                );
            }

            imagefilter($resized, IMG_FILTER_GRAYSCALE);
            imagefilter($resized, IMG_FILTER_CONTRAST, -15);

            $reader = new QrReader(
                $resized,
                QrReader::SOURCE_TYPE_RESOURCE,
                false,
            );

            $decoded = $reader->text();

            return is_string($decoded) ? trim($decoded) : null;
        } catch (Throwable) {
            return null;
        } finally {
            if (isset($ownsResized) && $ownsResized) {
                imagedestroy($resized);
            }
            imagedestroy($source);
        }
    }
}
