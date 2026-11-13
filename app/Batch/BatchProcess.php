<?php

namespace App\Batch;

/**
 * Traitement par lots (anciens scripts database/process_*.php).
 *
 * Exécuté par une commande Artisan planifiée (routes/console.php) ou
 * déclenché manuellement depuis la modération. Le journal produit est
 * transmis au fur et à mesure au $sink (sortie console) et renvoyé en fin
 * d'exécution.
 */
abstract class BatchProcess
{
    /** @var callable(string): void|null */
    private $sink = null;

    private string $output = '';

    /** Résultat structuré éventuel (compteurs) exposé à l'appelant. */
    protected ?array $result = null;

    /**
     * @param  list<string>  $argv  Options façon ligne de commande (ex. ['--force', '--year=2025'])
     * @return array{exit: int, result: array|null, output: string}
     */
    public function run(array $argv = [], ?callable $sink = null): array
    {
        $this->sink   = $sink;
        $this->output = '';
        $this->result = null;

        $exit = $this->process($argv);

        return ['exit' => $exit, 'result' => $this->result, 'output' => $this->output];
    }

    /**
     * @param  list<string>  $argv
     */
    abstract protected function process(array $argv): int;

    protected function log(string $message): void
    {
        $this->output .= $message;
        if ($this->sink !== null) {
            ($this->sink)($message);
        }
    }

    protected function finish(int $code): int
    {
        return $code;
    }
}
