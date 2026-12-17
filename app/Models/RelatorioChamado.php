<?php

namespace App\Models;

use App\MyLibs\RTG;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RelatorioChamado extends Model
{
    use HasFactory;
    protected $table = 'CHAMADO';
    protected $primaryKey =  'CHAMADO_ID';
    public $timestamps = false;
    public static $snakeAttributes = false;
    protected $fillable = [
        "PACIENTE_ID",
        "TG_CHAMADO_ID",
        "TG_PRIORIDADE_ID",
        "CHAMADO_DATA",
        "CHAMADO_OBSERVACAO",
        "UNIDADE_ID_SOLICITANTE",
        "UNIDADE_ID_DESTINO",
        "CHAMADO_HORARIO_ATENDIMENTO",
        "CHAMADO_SETOR_SOLICITANTE",
        "CHAMADO_LEITO_SOLICITANTE",
        "CHAMADO_SETOR_DESTINO",
        "CHAMADO_LEITO_DESTINO",
        "CHAMADO_DISPOSITIVOS",
        "CHAMADO_PESO",
        "TG_TIPO_PRECAUCAO_ID",
        "TG_SUPORTE_O2_ID",
        "TG_SUPORTE_HEMODINAMICO_ID",
        "CHAMADO_TEMPERATURA",
        "CHAMADO_FREQUENCIA_CARDIACA",
        "CHAMADO_PRESSAO_ARTERIAL",
        "CHAMADO_SATURACAO_O2",
        "CHAMADO_ESCALA_GLASGOW",
        "CHAMADO_CONSELHO_PROFISSIONAL",
        "CHAMADO_NUMERO_CONSELHO",
        "CHAMADO_PROFISSIONAL_SOLICITANTE",
        "CHAMADO_AMBULANCIA_EXTRA",
    ];

    public function unidadeSolicitante(){
        return $this->belongsTo(Unidade::class, 'UNIDADE_ID_SOLICITANTE', 'UNIDADE_ID');
    }

    public function unidadeDestino(){
        return $this->belongsTo(Unidade::class, 'UNIDADE_ID_DESTINO', 'UNIDADE_ID');
    }

    public function chamadoEquipe(){
        return $this->belongsTo(ChamadoEquipe::class, 'CHAMADO_ID', 'CHAMADO_ID');
    }

    public function chamadoDiagnostico(){
        return $this->belongsTo(ChamadoDiagnostico::class, 'CHAMADO_ID', 'CHAMADO_ID');
    }

    public function chamadoProcedimento()
    {
        return $this->belongsTo(ChamadoProcedimento::class, "CHAMADO_ID", "CHAMADO_ID");
    }

    public function paciente(){
        return $this->belongsTo(Paciente::class, 'PACIENTE_ID', 'PACIENTE_ID');
    }

    public function chamadoSituacao(){
        return $this->hasOne(ChamadoSituacao::class, 'CHAMADO_ID', 'CHAMADO_ID')
            ->whereRaw('CHAMADO_SITUACAO_DATA = (
                select max(cs.CHAMADO_SITUACAO_DATA)
                from CHAMADO_SITUACAO cs
                where cs.CHAMADO_ID = CHAMADO_SITUACAO.CHAMADO_ID
            )'
        );
    }

    public function chamadoPrioridade(){
        return $this->belongsTo(TabelaGenerica::class, 'TG_PRIORIDADE_ID', 'COLUNA_ID')
        ->WHERE('TABELA_ID', RTG::PRIORIDADE_PACIENTE);
    }

    public static function listar($request = null) {

        $dados = self::with([
            'paciente',
            'chamadoDiagnostico',
            'chamadoDiagnostico.diagnostico',
            'chamadoProcedimento',
            'chamadoProcedimento.procedimento',
            'unidadeSolicitante',
            'unidadeDestino',
            'chamadoEquipe',
            'chamadoEquipe.equipe',
            'chamadoEquipe.equipe.veiculo',
            'chamadoEquipe.equipe.equipeProfissional',
            'chamadoEquipe.equipe.equipeProfissional.profissional',
            'chamadoEquipe.equipe.equipeProfissional.profissional.tipoProfissional',
            'chamadoSituacao',
            'chamadoSituacao.situacao',
            'chamadoPrioridade',
        ]);


        if ($request) {
            //TABELA CHAMADO_SITUACAO
            $CHAMADO_SITUACAO_ID = isset($request["CHAMADO_SITUACAO_ID"]) ? $request["CHAMADO_SITUACAO_ID"] : NULL;

            //TABELA PACIENTE
            $PACIENTE_VULNERABILIDADE_SOCIAL = isset($request["PACIENTE_VULNERABILIDADE_SOCIAL"]) ? $request["PACIENTE_VULNERABILIDADE_SOCIAL"] : NULL;

            $UNIDADE_ID_SOLICITANTE = isset($request["UNIDADE_ID_SOLICITANTE"]) ? $request["UNIDADE_ID_SOLICITANTE"] : NULL;
            $UNIDADE_ID_DESTINO = isset($request["UNIDADE_ID_DESTINO"]) ? $request["UNIDADE_ID_DESTINO"] : NULL;

            //TABELA CHAMADO_DIAGNOSTICO
            $DIAGNOSTICO_ID = isset($request["DIAGNOSTICO_ID"]) ? $request["DIAGNOSTICO_ID"] : NULL;

            //TABELA CHAMADO_PRIORIDADE
            $TG_PRIORIDADE_ID = isset($request["TG_PRIORIDADE_ID"]) ? $request["TG_PRIORIDADE_ID"] : NULL;

            //TABELA CHAMADO_PROCEDIMENTO
            $PROCEDIMENTO_ID = isset($request["PROCEDIMENTO_ID"]) ? $request["PROCEDIMENTO_ID"] : NULL;

            //TABELAS CHAMADO_EQUIPE EQUIPE VEICULO
            $VEICULO_ID = isset($request["VEICULO_ID"]) ? $request["VEICULO_ID"] : NULL;

            $CHAMADO_DATA_PERIODO = isset($request["CHAMADO_DATA_PERIODO"]) ? $request["CHAMADO_DATA_PERIODO"] : NULL;
            
            $dados = $dados
            ->when($CHAMADO_SITUACAO_ID, function($q, $c){
                return $q->whereHas('chamadoSituacao', function($sub) use ($c){
                    $sub->where('CHAMADO_SITUACAO.CHAMADO_SITUACAO_ID', $c);
                });
            })
            ->when($DIAGNOSTICO_ID, function($q, $c){
                return $q->whereHas('chamadoDiagnostico', function($sub) use ($c){
                    $sub->where('CHAMADO_DIAGNOSTICO.DIAGNOSTICO_ID', $c);
                });
            })
            ->when($PROCEDIMENTO_ID, function($q, $c){
                return $q->whereHas('chamadoProcedimento', function($sub) use ($c){
                    $sub->where('CHAMADO_PROCEDIMENTO.PROCEDIMENTO_ID', $c);
                });
            })
            ->when($VEICULO_ID, function($q, $c){
                return $q->whereHas('chamadoEquipe.equipe', function($sub) use ($c){
                    $sub->where('EQUIPE.VEICULO_ID', $c);
                });
            })
            ->when($TG_PRIORIDADE_ID, function($q, $c){
                return $q->where('TG_PRIORIDADE_ID', $c);
            })
            // ->when($PACIENTE_VULNERABILIDADE_SOCIAL, function($q, $c){
            //     return $q->whereHas('paciente', function($sub) use ($c){
            //         $sub->where('PACIENTE.PACIENTE_VULNERABILIDADE_SOCIAL', $c);
            //     });
            // })
            ->when($UNIDADE_ID_SOLICITANTE, function($q, $c){
                return $q->where('UNIDADE_ID_SOLICITANTE', '=', $c);
            })
            ->when($UNIDADE_ID_DESTINO, function($q, $c){
                return $q->where('UNIDADE_ID_DESTINO', '=', $c);
            })
            ->when($CHAMADO_DATA_PERIODO, function($q, $c){
                return $q->whereBetween('CHAMADO_DATA', $c);
            });
        }

        
        $dados = $dados
        ->orderBy('CHAMADO_DATA')
        ->paginate();

        return $dados;

    }

    
}
