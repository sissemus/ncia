<?php

namespace App\Http\Controllers;

use App\Models\Chamado;
use App\Models\Diagnostico;
use App\Models\Procedimento;
use App\Models\RelatorioChamado;
use App\Models\TabelaGenerica;
use App\Models\Unidade;
use App\Models\Usuario;
use App\Models\Veiculo;
use App\MyLibs\RTG;
use Carbon\Carbon;
use Eltonwebnet\JasperRdr\JasperRdr;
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

    public function chamadosListar(Request $request)
    {
        return RelatorioChamado::listar($request->input());
    }

    public function indicadores(Request $request)
    {
        return response()->json(RelatorioChamado::indicadores($request->input()));
    }

    public function exportar(Request $request)
    {
        $filtros = $request->input();
        $dados = RelatorioChamado::dadosExportacao($filtros);

        if ($dados->isEmpty()) {
            return response()->json(['message' => 'Nenhum chamado encontrado para os filtros informados.'], 422);
        }

        $periodo = RelatorioChamado::normalizarPeriodo($filtros['periodo'] ?? null);
        $parametros = [
            'pPeriodo' => $periodo
                ? Carbon::parse($periodo[0])->format('d/m/Y') . ' a ' . Carbon::parse($periodo[1])->format('d/m/Y')
                : 'Todo o período',
            'pFiltros' => $this->descreverFiltros($filtros),
            'pTotal' => (string) $dados->count(),
            'pGeradoEm' => now()->format('d/m/Y H:i'),
            'pSistema' => 'CIA - Central Interna de Ambulância',
        ];

        // O JasperRdr passa os parâmetros pela linha de comando, onde a codificação depende do
        // ambiente (cmd/Apache/locale) e quebra os acentos. Envia em Base64 (só ASCII) e o
        // relatório decodifica em UTF-8 (parâmetros "...B64" no .jrxml).
        $parametrosB64 = [];
        foreach ($parametros as $nome => $valor) {
            $parametrosB64[$nome . 'B64'] = base64_encode((string) $valor);
        }
        $parametros = $parametrosB64;

        $result = JasperRdr::render(
            json_encode($dados, JSON_UNESCAPED_UNICODE),
            resource_path('reports/builds/RelatoriosEIndicadores.jasper'),
            $parametros,
            'xlsx'
        );

        if ($result['hasError']) {
            // Em caso de erro o JasperRdr mantém o JSON de entrada no storage.
            @unlink($result['json']);
            return response()->json(['message' => 'Não foi possível gerar o relatório.'], 500);
        }

        return response()
            ->download($result['report'], 'RelatoriosEIndicadores.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * Texto legível dos filtros aplicados (cabeçalho da planilha).
     */
    private function descreverFiltros(array $f)
    {
        $partes = [];
        $ids = function ($v) {
            return array_values(array_filter((array) $v, function ($x) { return $x !== null && $x !== ''; }));
        };

        if ($s = $ids($f['SITUACOES'] ?? [])) {
            $partes[] = 'Situação: ' . TabelaGenerica::where('TABELA_ID', RTG::SITUACAO_CHAMADO)
                ->whereIn('COLUNA_ID', $s)->pluck('DESCRICAO')->implode(', ');
        }
        if ($p = $ids($f['PRIORIDADES'] ?? [])) {
            $partes[] = 'Prioridade: ' . TabelaGenerica::where('TABELA_ID', RTG::PRIORIDADE_PACIENTE)
                ->whereIn('COLUNA_ID', $p)->pluck('DESCRICAO')->implode(', ');
        }
        if (!empty($f['UNIDADE_ID_SOLICITANTE'])) {
            $partes[] = 'Unidade Solicitante: ' . optional(Unidade::find($f['UNIDADE_ID_SOLICITANTE']))->UNIDADE_NOME;
        }
        if (!empty($f['UNIDADE_ID_DESTINO'])) {
            $partes[] = 'Unidade Destino: ' . optional(Unidade::find($f['UNIDADE_ID_DESTINO']))->UNIDADE_NOME;
        }
        if (!empty($f['DIAGNOSTICO_ID'])) {
            $partes[] = 'Diagnóstico: ' . optional(Diagnostico::find($f['DIAGNOSTICO_ID']))->DIAGNOSTICO_DESCRICAO;
        }
        if (!empty($f['PROCEDIMENTO_ID'])) {
            $partes[] = 'Procedimento: ' . optional(Procedimento::find($f['PROCEDIMENTO_ID']))->PROCEDIMENTO_DESCRICAO;
        }
        $vuln = $f['PACIENTE_VULNERABILIDADE_SOCIAL'] ?? null;
        if (in_array($vuln, [0, 1, '0', '1'], true)) {
            $partes[] = 'Vulnerabilidade: ' . ((int) $vuln ? 'Sim' : 'Não');
        }
        if (!empty($f['VEICULO_ID'])) {
            $partes[] = 'Veículo: ' . optional(Veiculo::find($f['VEICULO_ID']))->VEICULO_IDENTIFICACAO;
        }

        return $partes ? implode('; ', $partes) : 'Nenhum';
    }

    public function relatoriosEIndicadores(Request $request)
    {
        // Listas completas (sem paginação), incluindo inativos: o relatório cobre o histórico.
        $unidades = Unidade::orderBy('UNIDADE_NOME')->get();
        $diagnosticos = Diagnostico::orderBy('DIAGNOSTICO_DESCRICAO')->get();
        $procedimentos = Procedimento::orderBy('PROCEDIMENTO_DESCRICAO')->get();

        $cores = [
            'VERMELHO' => 'red',
            'LARANJA'  => 'orange',
            'AMARELO'  => 'yellow',
            'VERDE'    => 'green',
            'AZUL'     => 'blue',
        ];

        $cores = [
            1 => 'red',
            2 => 'orange',
            3 => 'yellow',
            4 => 'green',
            5 => 'blue',
        ];

        $prioridades = TabelaGenerica::pesquisar(new Request([
            'TABELA_ID' => 11,
            'ATIVO' => 1,
        ]))
        ->where('COLUNA_ID', '>', 0)
        ->map(function ($p) use ($cores) {
            $p->cor = $cores[$p->COLUNA_ID] ?? 'grey';   // ajuste o nome da coluna
            return $p;
        })->values();

        // dd($prioridades);

        $veiculos = Veiculo::orderBy('VEICULO_IDENTIFICACAO')->get();

        $situacoes = TabelaGenerica::situacaoChamado()
            ->whereIn('COLUNA_ID', RelatorioChamado::SITUACOES_FILTRO)
            ->sortBy(function ($s) {
                return array_search((int) $s->COLUNA_ID, RelatorioChamado::SITUACOES_FILTRO);
            })
            ->values();

        return view('relatorio.relatorios_e_indicadores', compact('unidades', 'diagnosticos','procedimentos', 'veiculos', 'prioridades', 'situacoes'))
            ->with([
                'usuario' => Usuario::getById(auth()->id()),
            ]);

        

    }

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
