<?php

namespace App\Http\Middleware;

use App\Services\PerfilConsultaService;
use Closure;
use Illuminate\Http\Request;

/**
 * Bloqueia qualquer requisição de escrita (POST/PUT/PATCH/DELETE) de usuários
 * com perfil somente consulta (COORDENAÇÃO CIA), exceto a troca da própria senha
 * e a consulta/impressão de relatórios (POSTs que só leem dados, sem gravar no banco).
 */
class SomenteLeitura
{
    const ROTAS_LIBERADAS = ['alterar-senha'];
    const CAMINHOS_LIBERADOS = ['relatorio/*_impressao', 'relatorio/chamadosListar'];

    public function handle(Request $request, Closure $next)
    {
        if (!$request->isMethodSafe()
            && !in_array(optional($request->route())->getName(), self::ROTAS_LIBERADAS, true)
            && !$request->is(...self::CAMINHOS_LIBERADOS)
            && PerfilConsultaService::somenteConsulta()) {
            abort(403, 'Perfil somente consulta: operação não permitida.');
        }

        return $next($request);
    }
}
