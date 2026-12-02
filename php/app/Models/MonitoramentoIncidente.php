<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MonitoramentoIncidente extends Model
{
    public $timestamps = false;

    protected $fillable = ['servico', 'nivel', 'detalhe', 'aberto_em', 'resolvido_em'];

    protected $casts = ['aberto_em' => 'datetime', 'resolvido_em' => 'datetime'];
}
