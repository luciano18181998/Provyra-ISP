<?php

/*
 * Buscar e liberar ONU por Telnet (OLT Cianet). IP, porta, usuário e senha vêm do cadastro da OLT no painel.
 * ATENÇÃO: em 19/12/2026 uma tentativa de login por Telnet travou a OLT e derrubou quase todos os clientes
 * por cerca de 1 minuto. Cada busca ou liberação faz um login. Usar só sabendo disso, de madrugada.
 * Para desligar: cadastro da OLT → Tipo = "Não usar".
 */
return [
    'liberar' => (bool) env('OLT_LIBERAR', true), // false = só consulta. Ligado em 28/12/2026 com o ok do dono
    'senha_enable' => (string) env('OLT_TELNET_SENHA_ENABLE', ''), // vazio se a OLT não pedir
];
