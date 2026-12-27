<?php

namespace App\Ai\Tools;

use App\Auth\InsufficientScopeException;
use App\Auth\Principal;
use App\Enums\Scope;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Base of every tool. The same instance logic serves the agent, the MCP server and the REST API, so the scope
 * check and validation cannot differ between them.
 */
abstract class KnowledgeTool implements Tool
{
    public function __construct(protected Principal $principal) {}

    abstract public static function name(): string;

    abstract public static function scope(): Scope;

    /**
     * @return array<string, list<mixed>>
     */
    abstract protected function rules(): array;

    /**
     * @param  array<string, mixed>  $arguments
     */
    abstract protected function execute(array $arguments): string;

    /**
     * Called by the agent loop. Errors become text, so the model can correct its arguments.
     */
    public function handle(Request $request): string
    {
        try {
            return $this->run($request->all());
        } catch (ValidationException $exception) {
            return 'Error: '.implode(' ', $exception->validator->errors()->all());
        } catch (InsufficientScopeException $exception) {
            return 'Error: '.$exception->getMessage();
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function run(array $arguments): string
    {
        return $this->execute($this->check($arguments));
    }

    /**
     * Authorize and validate without running.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function check(array $arguments): array
    {
        $this->principal->authorize(static::scope());

        return Validator::validate($arguments, $this->rules());
    }
}
