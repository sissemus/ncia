<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Jaspersoft\Client\Client;
use Jaspersoft\Exception\RESTRequestException;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RelatorioController extends Controller
{
    protected $client = null;
    protected $headers = [];

    public function __construct() {
        $this->client = new Client(
            'http://172.17.4.12:8080/jasperserver',
            'jasperadmin',
            'jasperadmin'
        );
        $this->headers = [
            'Content-Type' => 'application/pdf',
        ];
    }    

    // public function veiculoQtdAtend(Request $request)
    // {
    //     $formato = $request->input('formato') === 'xlsx' ? 'xlsx' : 'pdf';
        
    //     return view('relatorio.relatorio_veiculo_qtd_atend_view')
    //         ->with([
    //             // 'menus' => Usuario::getUserMenu(),
    //             'usuario' => Usuario::getById(auth()->id()),
    //         ]);

    // }

    public function relatorioUnidadeQtdAtendimentos(Request $request)
    {

        return view('relatorio.relatorio_unidade_qtd_atendimentos')
            ->with([
                'usuario' => Usuario::getById(auth()->id()),
            ]);

    }

    public function relatorioVeiculoQtdAtendimentos(Request $request)
    {
    
        return view('relatorio.relatorio_veiculo_qtd_atendimentos')
            ->with([
                'usuario' => Usuario::getById(auth()->id()),
            ]);

    }

    public function relatorioPrioridadeQtdAtendimentos(Request $request)
    {
    
        return view('relatorio.relatorio_prioridade_qtd_atendimentos')
            ->with([
                'usuario' => Usuario::getById(auth()->id()),
            ]);

    }

    public function relatorioResumos(Request $request)
    {

        return view('relatorio.relatorio_resumos_view')
            ->with([
                'usuario' => Usuario::getById(auth()->id()),
            ]);

    }
    
    public function relatorioResumosImpressao(Request $request)
    {
                
        $request->validate([
            'dataInicial'      => 'required|date',
            'dataFinal'        => 'required|date|after_or_equal:dataInicial',
            'formatoRelatorio' => 'required|in:pdf,xlsx,docx,pptx',
        ]);
            
        $formato = $request->post('formatoRelatorio');

        $url = '/reports/NCIA/' . $request->post('relatorioNome') . ($formato == "xlsx" ? "SC" : "");

        $parametros = [
            'pDataChamadoIni' => $request->post('dataInicial') . ' 00:00:00',
            'pDataChamadoFim' => $request->post('dataFinal') . ' 23:59:59',
        ];

        try {
            $report = $this->client
            ->reportService()
            ->runReport($url, $formato, null, null, $parametros);
        } catch (RESTRequestException $e) {
            Log::error('[Jasper] Falha no relatório', [
                'status' => $e->statusCode, 'url' => $url, 'formato' => $formato,
            ]);
            return back()
                ->withErrors(['formatoRelatorio' => "Não foi possível gerar o relatório (erro {$e->statusCode})."])
                ->withInput();
        }

        $arquivo = 'relatorios/' . Str::uuid() . ".{$formato}";
        Storage::put($arquivo, $report);

        return response()
            ->download(storage_path("app/{$arquivo}"), "Relatorio.{$formato}", $this->headers)
            ->deleteFileAfterSend(true);
    }

    // public function relatorioVeiculoQtdAtendImpressao(Request $request)
    // {
    //     $request->validate([
    //         'dataInicial'      => 'required|date',
    //         'dataFinal'        => 'required|date|after_or_equal:dataInicial',
    //         'formatoRelatorio' => 'required|in:pdf,xlsx,docx,pptx',
    //     ]);

    //     $url     = '/reports/NCIA/' . $request->post('relatorioNome');

    //     $formato = $request->post('formatoRelatorio');

    //     $parametros = [
    //         'pDataChamadoIni' => $request->post('dataInicial') . ' 00:00:00',
    //         'pDataChamadoFim' => $request->post('dataFinal') . ' 23:59:59',
    //     ];

    //     try {
    //         $report = $this->client
    //         ->reportService()
    //         ->runReport($url, $formato, null, null, $parametros);
    //     } catch (RESTRequestException $e) {
    //         Log::error('[Jasper] Falha no relatório', [
    //             'status' => $e->statusCode, 'url' => $url, 'formato' => $formato,
    //         ]);
    //         return back()
    //             ->withErrors(['formatoRelatorio' => "Não foi possível gerar o relatório (erro {$e->statusCode})."])
    //             ->withInput();
    //     }

    //     $arquivo = 'relatorios/' . Str::uuid() . ".{$formato}";
    //     Storage::put($arquivo, $report);

    //     return response()
    //         ->download(storage_path("app/{$arquivo}"), "Relatorio.{$formato}", $this->headers)
    //         ->deleteFileAfterSend(true);
    // }

    // public function relatorioVeiculoQtdAtendImpressao(Request $request) {
    //     $urlRelatorio = $request->post("urlRelatorio");
    //     $dataInicial = $request->post("dataInicial");
    //     $dataFinal = $request->post("dataFinal");
    //     $formatoRelatorio = $request->post("formatoRelatorio");
    //     $eventoIds = $request->post("eventoIds");

    //     $parametros = [
    //         'pDataChamadoIni' => $dataInicial,
    //         'pDataChamadoFim' => $dataFinal,
    //     ];
    //     $relatorio = [
    //         'url' => $urlRelatorio,
    //         'formatoSaida' => $formatoRelatorio,
    //     ];

    //     $report = $this->client
    //         ->reportService()
    //         ->runReport($relatorio["url"], $relatorio["formatoSaida"], NULL, NULL, $parametros);

    //     $md5 = md5(now());
    //     Storage::put("public/{$md5}.{$relatorio['formatoSaida']}", $report);
    //     return response()
    //         ->download(
    //             storage_path("app/public/{$md5}.{$relatorio['formatoSaida']}"),
    //             "RelatorioVeiculoQtdAtend.{$relatorio['formatoSaida']}",
    //             $this->headers,
    //         );
    // }
}
