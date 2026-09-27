<?php

declare(strict_types=1);

namespace Oriel\Oriel\Testing;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Imports\Exceptions\RowImportFailedException;
use Oriel\Oriel\Imports\Importer;
use Oriel\Oriel\Imports\Models\Import;
use PHPUnit\Framework\Assert;

/**
 * v5's TestableImport: one row through the importer's whole pipeline, hooks and save included, and
 * an assertion on how it ended. The error assertions are the ones v5 borrows from Livewire's
 * TestsValidation, written out here because no Livewire component holds the validator.
 */
final class TestableImport
{
    private ?Validator $validator = null;

    private ?string $rowFailureMessage = null;

    private bool $hasCompleted = false;

    public function __construct(
        private readonly Importer $importer,
    ) {}

    /**
     * Every column is mapped to the header of its own name unless a map says otherwise.
     *
     * @param  class-string<Importer>  $importer
     * @param  array<string, string>|null  $columnMap
     * @param  array<string, mixed>  $options
     */
    public static function make(string $importer, ?array $columnMap = null, array $options = [], ?Import $import = null): self
    {
        $import ??= new Import;
        $import->importer = $importer;

        if ($columnMap === null) {
            $columnMap = [];

            foreach ($importer::getColumns() as $column) {
                $columnMap[$column->getName()] = $column->getName();
            }
        }

        return new self($import->getImporter($columnMap, $options));
    }

    /** @param  array<string, mixed>  $data  one file row, keyed by header */
    public function import(array $data): self
    {
        $this->validator = null;
        $this->rowFailureMessage = null;
        $this->hasCompleted = false;

        try {
            ($this->importer)($data);
            $this->hasCompleted = true;
        } catch (ValidationException $exception) {
            $this->validator = $exception->validator;
        } catch (RowImportFailedException $exception) {
            $this->rowFailureMessage = $exception->getMessage();
        }

        return $this;
    }

    public function assertImported(): self
    {
        $this->assertHasNoErrors();
        $this->assertHasNoRowFailure();

        Assert::assertTrue($this->hasCompleted, 'Cannot assert imported: the latest importer invocation has not completed without an exception.');
        Assert::assertNotNull($this->getRecord(), 'Expected the row to be imported, but it was skipped.');

        return $this;
    }

    public function assertSkipped(): self
    {
        $this->assertHasNoErrors();
        $this->assertHasNoRowFailure();

        Assert::assertTrue($this->hasCompleted, 'Cannot assert skipped: the latest importer invocation has not completed without an exception.');
        Assert::assertNull($this->getRecord(), 'Expected the row to be skipped, but it was imported.');

        return $this;
    }

    public function assertHasRowFailure(?string $message = null): self
    {
        Assert::assertNotNull($this->rowFailureMessage, 'Importer has no row failure.');

        if ($message !== null) {
            Assert::assertSame($message, $this->rowFailureMessage, 'Importer row failure message does not match.');
        }

        return $this;
    }

    public function assertHasNoRowFailure(): self
    {
        Assert::assertNull($this->rowFailureMessage, "Importer has a row failure: [{$this->rowFailureMessage}].");

        return $this;
    }

    /**
     * A key alone asserts the key failed; a value names the rule or the message it failed with,
     * or is a closure handed the failed rules and the messages.
     *
     * @param  string|array<int|string, string|list<string>|Closure>  $keys
     */
    public function assertHasErrors(string|array $keys = []): self
    {
        Assert::assertTrue($this->errors()->isNotEmpty(), 'Importer has no validation errors.');

        foreach (self::expectations($keys) as $key => $expected) {
            $this->assertError($key, $expected);
        }

        return $this;
    }

    /** @param  string|array<int|string, string|list<string>|Closure>  $keys */
    public function assertOnlyHasErrors(string|array $keys = []): self
    {
        $this->assertHasErrors($keys);

        $unexpected = Arr::except($this->errors()->toArray(), array_keys(self::expectations($keys)));

        Assert::assertCount(0, $unexpected, 'Importer has unexpected validation errors: '.implode(', ', array_keys($unexpected)));

        return $this;
    }

    /**
     * A key alone asserts the key did not fail; a value names rules it did not fail.
     *
     * @param  string|array<int|string, string|list<string>>  $keys
     */
    public function assertHasNoErrors(string|array $keys = []): self
    {
        $errors = $this->errors();

        if ($keys === [] || $keys === '') {
            Assert::assertTrue($errors->isEmpty(), 'Importer has validation errors: '.json_encode($errors->toArray()));

            return $this;
        }

        foreach (self::expectations($keys) as $key => $rules) {
            if ($rules === null) {
                Assert::assertFalse($errors->has($key), "Importer has a validation error for [{$key}].");

                continue;
            }

            foreach ((array) $rules as $rule) {
                $rule = Str::before($rule, ':');

                Assert::assertNotContains(Str::studly($rule), $this->failedRuleNames($key, snake: false), "Importer has a [{$rule}] validation error for [{$key}].");
            }
        }

        return $this;
    }

    public function errors(): MessageBag
    {
        return $this->validator?->errors() ?? new MessageBag;
    }

    /** @return array<string, array<string, array<mixed>>> */
    public function failedRules(): array
    {
        return $this->validator?->failed() ?? [];
    }

    public function getRecord(): ?Model
    {
        return $this->importer->getRecord();
    }

    /** @param  string|list<string>|Closure|null  $expected */
    private function assertError(string $key, string|array|Closure|null $expected): void
    {
        $messages = $this->errors()->get($key);
        $failedRules = $this->failedRuleNames($key, snake: true);

        if ($expected === null) {
            Assert::assertTrue($this->errors()->has($key), "Importer is missing a validation error for [{$key}].");

            return;
        }

        if ($expected instanceof Closure) {
            Assert::assertTrue($expected($failedRules, $messages));

            return;
        }

        foreach ((array) $expected as $ruleOrMessage) {
            if (in_array(Str::before($ruleOrMessage, ':'), $failedRules, true)) {
                continue;
            }

            Assert::assertContains($ruleOrMessage, $messages, "Importer has no failed rule or message [{$ruleOrMessage}] for [{$key}].");
        }
    }

    /**
     * The rules a key failed: studly as the validator reports them, or snake as they are written.
     * A rule object keeps its class name either way.
     *
     * @return list<string>
     */
    private function failedRuleNames(string $key, bool $snake): array
    {
        $rules = array_map(strval(...), array_keys($this->failedRules()[$key] ?? []));

        return $snake ? array_map(static fn (string $rule): string => self::isRuleObject($rule) ? $rule : Str::snake($rule), $rules) : $rules;
    }

    /**
     * A rule object is reported by its class name, a string rule by a bare studly word. Not
     * class_exists(): `Date` and `File` are facade aliases.
     */
    private static function isRuleObject(string $rule): bool
    {
        return str_contains($rule, '\\') || is_a($rule, ValidationRule::class, true);
    }

    /**
     * `['email']` and `['email' => 'required']` alike, as key => expectation (null for a bare key).
     *
     * @template TExpectation
     *
     * @param  string|array<int|string, TExpectation|string>  $keys
     * @return array<string, TExpectation|string|null>
     */
    private static function expectations(string|array $keys): array
    {
        $expectations = [];

        foreach ((array) $keys as $key => $value) {
            if (is_int($key)) {
                if (! is_string($value)) {
                    throw new InvalidArgumentException('A bare error key is a string.');
                }

                $expectations[$value] = null;

                continue;
            }

            $expectations[$key] = $value;
        }

        return $expectations;
    }
}
