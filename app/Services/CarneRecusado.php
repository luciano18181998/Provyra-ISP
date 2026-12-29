<?php

namespace App\Services;

/** O Asaas recusou antes de criar qualquer cobrança: é seguro tentar de novo depois. */
class CarneRecusado extends \RuntimeException
{
}
