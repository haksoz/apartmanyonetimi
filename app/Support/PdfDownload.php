<?php

namespace App\Support;

use Spatie\LaravelPdf\Facades\Pdf;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class PdfDownload
{
    public function response(string $view, array $data, string $filename, bool $landscape = false): Response
    {
        return $this->render($view, $data, $filename, $landscape);
    }

    public function inline(string $view, array $data, string $filename, string $returnUrl): Response
    {
        return $this->render($view, $data, $filename, false, $returnUrl);
    }

    private function render(string $view, array $data, string $filename, bool $landscape, ?string $returnUrl = null): Response
    {
        $path = sys_get_temp_dir().'/'.uniqid('pdf_', true).'.pdf';

        try {
            $pdf = Pdf::view($view, $data)->format('a4')->margins(10, 10, 10, 10);
            if ($landscape) {
                $pdf->landscape();
            }
            if ($returnUrl !== null) {
                $pdf->dontCache();
            }
            $pdf->save($path);
            if (! is_file($path) || file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
                throw new \RuntimeException('PDF generation did not produce a valid PDF file.');
            }

            $headers = [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $returnUrl === null
                    ? 'attachment; filename="'.$filename.'-'.now()->format('Ymd-Hi').'.pdf"'
                    : 'inline; filename="'.$filename.'.pdf"',
            ];
            if ($returnUrl !== null) {
                $headers['Cache-Control'] = 'private, no-store';
            }

            return response()->file($path, $headers)->deleteFileAfterSend();
        } catch (Throwable $exception) {
            if (is_file($path)) {
                @unlink($path);
            }
            report($exception);

            $message = 'PDF şu anda oluşturulamadı. Lütfen biraz sonra tekrar deneyin.';
            if (request()->expectsJson()) {
                return response()->json(['message' => $message], 503);
            }

            $showExportHelp = $returnUrl === null;
            if ($showExportHelp) {
                $route = request()->route();
                $sourceRoute = \Illuminate\Support\Str::beforeLast($route->getName(), '.export');
                $parameters = array_merge(request()->query(), $route->parameters());
                unset($parameters['type']);
                $returnUrl = route($sourceRoute, $parameters);
            }

            return response()->view('errors.pdf-unavailable', compact('message', 'returnUrl', 'showExportHelp'), 503)
                ->header('Cache-Control', 'no-store');
        }
    }
}
