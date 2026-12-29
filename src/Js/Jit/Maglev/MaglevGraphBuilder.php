<?php

declare(strict_types=1);

namespace Phpromium\Js\Jit\Maglev;

use Phpromium\Js\Bytecode\Feedback;
use Phpromium\Js\Bytecode\Op;
use Phpromium\Js\Jit\Codegen\HandleScope;
use Phpromium\Js\Jit\Codegen\TaggedValue;
use Phpromium\Js\Jit\Deoptimizer\DeoptFrame;
use Phpromium\Js\Jit\Deoptimizer\DeoptimizeReason;
use Phpromium\Js\Jit\Deoptimizer\EagerDeoptInfo;
use Phpromium\Js\Jit\Deoptimizer\LazyDeoptInfo;
use Phpromium\Js\Jit\Maglev\Ir\BitcastUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\BranchControlNode;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfFloat64Compare;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfInt32Compare;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfRootConstant;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfToBooleanTrue;
use Phpromium\Js\Jit\Maglev\Ir\BranchIfUndefinedOrNull;
use Phpromium\Js\Jit\Maglev\Ir\CallKnownJSFunction;
use Phpromium\Js\Jit\Maglev\Ir\ChangeInt32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\ChangeUint32ToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CheckedNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\CheckedSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\CheckedUint32ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\CheckHandlePressure;
use Phpromium\Js\Jit\Maglev\Ir\CheckNotHole;
use Phpromium\Js\Jit\Maglev\Ir\CheckNumber;
use Phpromium\Js\Jit\Maglev\Ir\Constant;
use Phpromium\Js\Jit\Maglev\Ir\ControlNode;
use Phpromium\Js\Jit\Maglev\Ir\Deopt;
use Phpromium\Js\Jit\Maglev\Ir\Float64Add;
use Phpromium\Js\Jit\Maglev\Ir\Float64Compare;
use Phpromium\Js\Jit\Maglev\Ir\Float64Divide;
use Phpromium\Js\Jit\Maglev\Ir\Float64Modulus;
use Phpromium\Js\Jit\Maglev\Ir\Float64Multiply;
use Phpromium\Js\Jit\Maglev\Ir\Float64Negate;
use Phpromium\Js\Jit\Maglev\Ir\Float64Subtract;
use Phpromium\Js\Jit\Maglev\Ir\Float64ToTagged;
use Phpromium\Js\Jit\Maglev\Ir\FunctionEntryStackCheck;
use Phpromium\Js\Jit\Maglev\Ir\HeapConstant;
use Phpromium\Js\Jit\Maglev\Ir\InitialValue;
use Phpromium\Js\Jit\Maglev\Ir\Int32AddWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseAnd;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseNot;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseOr;
use Phpromium\Js\Jit\Maglev\Ir\Int32BitwiseXor;
use Phpromium\Js\Jit\Maglev\Ir\Int32Compare;
use Phpromium\Js\Jit\Maglev\Ir\Int32ModulusWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32MultiplyWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32NegateWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftLeft;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftRight;
use Phpromium\Js\Jit\Maglev\Ir\Int32ShiftRightLogical;
use Phpromium\Js\Jit\Maglev\Ir\Int32SubtractWithOverflow;
use Phpromium\Js\Jit\Maglev\Ir\Int32ToNumber;
use Phpromium\Js\Jit\Maglev\Ir\JumpLoop;
use Phpromium\Js\Jit\Maglev\Ir\LogicalNot;
use Phpromium\Js\Jit\Maglev\Ir\NodeBase;
use Phpromium\Js\Jit\Maglev\Ir\Phi;
use Phpromium\Js\Jit\Maglev\Ir\ReduceInterruptBudget;
use Phpromium\Js\Jit\Maglev\Ir\ReturnNode;
use Phpromium\Js\Jit\Maglev\Ir\SmiConstant;
use Phpromium\Js\Jit\Maglev\Ir\TaggedEqual;
use Phpromium\Js\Jit\Maglev\Ir\ToBoolean;
use Phpromium\Js\Jit\Maglev\Ir\TruncateFloat64ToInt32;
use Phpromium\Js\Jit\Maglev\Ir\Uint32ToNumber;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeNumberToFloat64;
use Phpromium\Js\Jit\Maglev\Ir\UnsafeSmiUntag;
use Phpromium\Js\Jit\Maglev\Ir\ValueNode;
use Phpromium\Js\Runtime\Conversions;
use Phpromium\Js\Runtime\ScriptFunction;

final class MaglevGraphBuilder
{
    use BuildsHeapOperations;

    private const FLOAT64_OPERATIONS = [
        Op::ADD => Float64Add::class, Op::SUB => Float64Subtract::class, Op::MUL => Float64Multiply::class,
        Op::DIV => Float64Divide::class, Op::MOD => Float64Modulus::class,
    ];
    private const INT32_OPERATIONS = [
        Op::ADD => Int32AddWithOverflow::class, Op::SUB => Int32SubtractWithOverflow::class,
        Op::MUL => Int32MultiplyWithOverflow::class, Op::MOD => Int32ModulusWithOverflow::class,
    ];
    private const BITWISE_OPERATIONS = [
        Op::BIT_AND => Int32BitwiseAnd::class, Op::BIT_OR => Int32BitwiseOr::class, Op::BIT_XOR => Int32BitwiseXor::class,
        Op::SHIFT_LEFT => Int32ShiftLeft::class, Op::SHIFT_RIGHT => Int32ShiftRight::class,
        Op::SHIFT_RIGHT_UNSIGNED => Int32ShiftRightLogical::class,
    ];

    private const MAX_PEELED_LOOP_SIZE = 130;
    private const MAX_PEELED_SIZE_CUMULATIVE = 300;

    private readonly int $exitOffset;
    private readonly MaglevReducer $reducer;
    private readonly BytecodeAnalysis $analysis;
    private readonly int $entryPoint;
    private ?BasicBlock $block;
    private InterpreterFrameState $state;
    private ?DeoptFrame $checkpoint = null;
    private int $pc;
    /** @var array<int,list<Edge>> */
    private array $pendingEdges = [];
    /** @var array<int,BasicBlock> */
    private array $openLoops = [];
    /** @var array<int,array<int,Phi>> */
    private array $loopPhis = [];
    /** @var array<int,true> */
    private array $peeledLoops = [];
    private ?int $peelingLoop = null;
    private InitialValue $function;
    private InitialValue $receiver;

    public function __construct(
        private readonly MaglevCompilationInfo $info,
        private readonly Graph $graph = new Graph(),
        private readonly ?MaglevCallSiteInfo $callSite = null,
    ) {
        $this->reducer = new MaglevReducer($this->graph);
        $this->analysis = $info->analysis;
        $this->exitOffset = count($info->code->instructions);
        $this->entryPoint = $this->pc = $info->osrOffset ?? 0;
    }

    public function build(): Graph
    {
        $this->buildEntry();
        $this->buildBody();

        return $this->graph;
    }

    public function buildInlineFunction(BasicBlock $block): ?ValueNode
    {
        $this->block = $block;
        $this->state = new InterpreterFrameState($this->initialRegisters(), clone $this->callSite->aspects);
        foreach ($this->callSite->arguments as $register => $argument) {
            $this->set($register, $argument->resolve());
        }
        $this->buildBody();
        $this->enterOffset();
        if ($this->block === null) {
            return null;
        }
        $returned = $this->get($this->returnRegister());
        $returned->recordUseHint($this->callSite->call->useHints);

        return $this->tagged($returned);
    }

    /** @param list<NodeBase> $remainingNodes */
    public function finishInlinedBlockForCaller(ControlNode $control, array $remainingNodes): BasicBlock
    {
        array_push($this->block->nodes, ...$remainingNodes);
        $this->block->control = $control;

        return $this->block;
    }

    private function buildBody(): void
    {
        $instructions = $this->info->code->instructions;
        for (; $this->pc < $this->exitOffset; $this->pc++) {
            $this->enterOffset();
            if ($this->block !== null) {
                $this->visit($instructions[$this->pc]);
            }
        }
        foreach ($this->openLoops as $header) {
            $header->eliminatePhis();
        }
        $this->graph->resolveInputs();
    }

    /** @return array<int,ValueNode> */
    private function initialRegisters(): array
    {
        return array_map($this->graph->constant(...), $this->info->code->initialRegisters);
    }

    private function returnRegister(): int
    {
        return $this->info->code->registerCount;
    }

    /** @return array<int,true> */
    private function liveIn(int $pc): array
    {
        return $pc === $this->exitOffset ? [$this->returnRegister() => true] : $this->analysis->liveIn($pc);
    }

    private function deoptFrame(int $pc, array $registers, ?int $resultRegister = null, bool $isLoopEntry = false, bool $isConstructing = false, bool $isSuperCall = false): DeoptFrame
    {
        return new DeoptFrame($this->info->function, $pc, $registers, $this->callSite?->call->lazyDeoptInfo->frame, $resultRegister, $isLoopEntry, $this->info->isSpecialized ? null : $this->analysis->scopeRegister, $this->analysis->handlerAt($this->pc), $isConstructing, $isSuperCall);
    }

    private function buildEntry(): void
    {
        $this->block = $this->newBlock();
        $this->state = new InterpreterFrameState($this->initialRegisters(), new KnownNodeAspects());
        if (!$this->info->isSpecialized) {
            $this->graph->usesHandles = true;
            $this->graph->stackSlots = HandleScope::FRAME_WORDS;
            $this->block->nodes[] = $this->function = new InitialValue(StackSlot::FUNCTION_INDEX, NodeType::FUNCTION);
            $this->block->nodes[] = $this->receiver = new InitialValue(StackSlot::RECEIVER_INDEX, NodeType::UNKNOWN);
        }
        foreach ($this->info->entryRegisters() as $index => $register) {
            $initial = new InitialValue($index, $this->info->observedTypes[$register] ?? NodeType::UNKNOWN);
            $this->state->registers[$register] = $this->block->nodes[] = $initial;
        }
        if (!$this->info->isSpecialized && isset($this->liveIn($this->entryPoint)[$this->analysis->scopeRegister])) {
            $this->state->registers[$this->analysis->scopeRegister] ??= $this->loadSlot($this->function, ScriptFunction::class, 'scope');
        }
        $this->add(new FunctionEntryStackCheck());
        $this->add(new ReduceInterruptBudget());
    }

    private function newBlock(): BasicBlock
    {
        return $this->graph->blocks[] = new BasicBlock();
    }

    private function enterOffset(): void
    {
        $this->checkpoint = null;
        $edges = $this->pendingEdges[$this->pc] ?? [];
        unset($this->pendingEdges[$this->pc]);
        if ($edges !== []) {
            if ($this->block !== null) {
                $edges[] = Edge::jump($this->block, $this->state);
            }
            $this->startBlock($edges);
        }
        if ($this->block !== null && isset($this->analysis->loopAssignments[$this->pc])) {
            $this->shouldPeelLoop() ? $this->peelLoop() : $this->startLoop();
        }
    }

    private function shouldPeelLoop(): bool
    {
        $size = $this->analysis->loopSize($this->pc);

        return $this->info->isSpecialized
            && !isset($this->peeledLoops[$this->pc])
            && $this->analysis->isInnermostLoop($this->pc)
            && $size > 1
            && $size < self::MAX_PEELED_LOOP_SIZE
            && $size + $this->graph->peeledSize < self::MAX_PEELED_SIZE_CUMULATIVE;
    }

    private function peelLoop(): void
    {
        $this->graph->peeledSize += $this->analysis->loopSize($this->pc);
        $this->peeledLoops[$this->pc] = true;
        $this->peelingLoop = $this->pc;
    }

    /** @param non-empty-list<Edge> $edges */
    private function startBlock(array $edges): void
    {
        if (count($edges) > 1) {
            $edges = array_map($this->splitEdge(...), $edges);
        }
        $block = $this->newBlock();
        foreach ($edges as $edge) {
            $edge->connect($block);
        }
        $this->block = $block;
        $this->state = count($edges) === 1 ? $edges[0]->state : $this->mergeStates($edges);
    }

    private function splitEdge(Edge $edge): Edge
    {
        if (!$edge->isConditional()) {
            return $edge;
        }
        $split = $this->newBlock();
        $edge->connect($split);

        return Edge::jump($split, $edge->state);
    }

    /** @param non-empty-list<Edge> $edges */
    private function mergeStates(array $edges): InterpreterFrameState
    {
        $registers = $edges[0]->state->registers;
        foreach (array_keys($this->liveIn($this->pc)) as $register) {
            $registers[$register] = $this->mergeValue($register, $edges);
        }
        $aspects = clone $edges[0]->state->aspects;
        foreach (array_slice($edges, 1) as $edge) {
            $aspects->merge($edge->state->aspects);
        }

        return new InterpreterFrameState($registers, $aspects);
    }

    /** @param non-empty-list<Edge> $edges */
    private function mergeValue(int $register, array $edges): ValueNode
    {
        $first = $edges[0]->state->registers[$register];
        if (array_all($edges, static fn(Edge $edge) => $edge->state->registers[$register] === $first)) {
            return $first;
        }
        $type = 0;
        $inputs = [];
        foreach ($edges as $edge) {
            $value = $edge->state->registers[$register];
            $type |= $edge->state->aspects->typeOf($value);
            $inputs[] = $this->getTagged($value, $edge->state->aspects, $edge->from);
        }

        return $this->block->phis[] = new Phi($this->block, $type, ...$inputs);
    }

    private function startLoop(): void
    {
        $forward = Edge::jump($this->block, $this->state);
        $header = $this->newBlock();
        $forward->connect($header);
        $header->isLoopHeader = true;
        $live = $this->analysis->liveIn($this->pc);
        $registers = $this->state->registers;
        $header->loopEntryFrame = $this->deoptFrame($this->pc, array_intersect_key($registers, $live), isLoopEntry: true);
        $phis = [];
        foreach (array_keys(array_intersect_key($live, $this->analysis->loopAssignments[$this->pc])) as $register) {
            $input = $this->getTagged($registers[$register], $this->state->aspects, $forward->from);
            $phis[$register] = new Phi($header, NodeType::UNKNOWN, $input);
        }
        $header->phis = array_values($phis);
        $this->state = new InterpreterFrameState($phis + $registers, clone $this->state->aspects);
        $this->block = $this->openLoops[$this->pc] = $header;
        $this->loopPhis[$this->pc] = $phis;
    }

    private function visit(array $instruction): void
    {
        [$op, $a, $b, $c, $d] = $instruction;
        if (!$this->info->isSpecialized && $this->visitHeapOperation($op, $a, $b, $c, $d)) {
            return;
        }
        match ($op) {
            Op::LOAD_CONST => $this->set($a, $this->graph->constant($b)),
            Op::MOVE => $this->set($a, $this->get($b)),
            Op::LOAD_GLOBAL => $this->set($a, $this->graph->constant($this->info->loadGlobal($b))),
            Op::LOAD_SCOPED => $this->set($a, $this->graph->constant($this->info->loadScoped($b, $c))),
            Op::CHECK_INITIALIZED => $this->visitCheckInitialized($this->get($a)),
            Op::ADD, Op::SUB, Op::MUL, Op::DIV, Op::MOD => $this->visitArithmetic($op, $a, $this->get($b), $this->get($c)),
            Op::BIT_AND, Op::BIT_OR, Op::BIT_XOR, Op::SHIFT_LEFT, Op::SHIFT_RIGHT, Op::SHIFT_RIGHT_UNSIGNED => $this->visitBitwise($op, $a, $this->get($b), $this->get($c)),
            Op::EQUAL, Op::STRICT_EQUAL => $this->visitCompare(Operation::Equal, $a, $this->get($b), $this->get($c)),
            Op::NOT_EQUAL, Op::STRICT_NOT_EQUAL => $this->visitNotEqual($a, $this->get($b), $this->get($c)),
            Op::LESS => $this->visitCompare(Operation::LessThan, $a, $this->get($b), $this->get($c)),
            Op::LESS_EQUAL => $this->visitCompare(Operation::LessThanOrEqual, $a, $this->get($b), $this->get($c)),
            Op::GREATER => $this->visitCompare(Operation::GreaterThan, $a, $this->get($b), $this->get($c)),
            Op::GREATER_EQUAL => $this->visitCompare(Operation::GreaterThanOrEqual, $a, $this->get($b), $this->get($c)),
            Op::INCREMENT => $this->visitArithmetic(Op::ADD, $a, $this->get($b), $this->graph->smiConstant(1)),
            Op::DECREMENT => $this->visitArithmetic(Op::SUB, $a, $this->get($b), $this->graph->smiConstant(1)),
            Op::NEGATE => $this->visitNegate($a, $this->get($b)),
            Op::BIT_NOT => $this->visitBitwiseNot($a, $this->get($b)),
            Op::TO_NUMBER => $this->visitToNumber($a, $this->get($b)),
            Op::NOT => $this->visitNot($a, $this->get($b)),
            Op::JUMP => $this->jumpTo($a),
            Op::JUMP_IF_TRUE => $this->branchIfToBoolean($this->get($a), $b, $this->pc + 1),
            Op::JUMP_IF_FALSE => $this->branchIfToBoolean($this->get($a), $this->pc + 1, $b),
            Op::JUMP_IF_NULLISH => $this->branchIfNullish($this->get($a), $b, $this->pc + 1),
            Op::JUMP_IF_DEFINED => $this->branchIfDefined($this->get($a), $b, $this->pc + 1),
            Op::JUMP_LOOP => $this->visitJumpLoop($a),
            Op::CALL => $this->visitCall($a, $this->get($b), $this->get($c), array_map($this->get(...), $d)),
            Op::RETURN => $this->visitReturn($this->get($a)),
            default => throw new MaglevBailout(Op::name($op) . ' is not supported'),
        };
    }

    private function get(int $register): ValueNode
    {
        return $this->state->registers[$register];
    }

    private function set(int $register, ValueNode $value): void
    {
        $this->state->registers[$register] = $value;
    }

    /**
     * @template T of NodeBase
     * @param T $node
     * @return (T is ValueNode ? ValueNode : T)
     */
    private function add(NodeBase $node): NodeBase
    {
        if ($node instanceof ValueNode) {
            $equivalent = $this->reducer->reduce($node) ?? $this->state->aspects->findExpression($node);
            if ($equivalent !== null) {
                return $equivalent;
            }
            $this->state->aspects->recordExpression($node);
        }
        if ($node::DEOPTIMIZE_REASON !== null) {
            $node->eagerDeoptInfo = new EagerDeoptInfo($this->checkpoint(), $node::DEOPTIMIZE_REASON);
        }

        return $this->block->nodes[] = $node;
    }

    private function checkpoint(): DeoptFrame
    {
        return $this->checkpoint ??= $this->deoptFrame($this->pc, array_intersect_key($this->state->registers, $this->analysis->liveIn($this->pc)));
    }

    private function finishBlock(ControlNode $control): void
    {
        $this->block->control = $control;
        $this->block = null;
    }

    private function deoptimize(DeoptimizeReason $reason): void
    {
        $deopt = new Deopt();
        $deopt->eagerDeoptInfo = new EagerDeoptInfo($this->checkpoint(), $reason);
        $this->finishBlock($deopt);
    }

    private function hasInt32Feedback(): ?bool
    {
        $feedback = $this->info->code->feedback[$this->pc];
        if ($feedback === Feedback::NONE) {
            $this->deoptimize(DeoptimizeReason::InsufficientTypeFeedback);
            return null;
        }
        if (($feedback & ~(Feedback::INTEGER | Feedback::NUMBER)) !== 0) {
            throw new MaglevBailout('non-numeric feedback');
        }

        return $feedback === Feedback::INTEGER;
    }

    private function visitCheckInitialized(ValueNode $value): void
    {
        if (($this->state->aspects->typeOf($value) & NodeType::HOLE) !== 0) {
            $this->add(new CheckNotHole($value));
            $this->state->aspects->narrowType($value, NodeType::UNKNOWN & ~NodeType::HOLE);
        }
    }

    private function visitArithmetic(int $op, int $target, ValueNode $left, ValueNode $right): void
    {
        $isInt32 = $this->hasInt32Feedback();
        if ($isInt32 === null) {
            return;
        }
        $isInt32 = $isInt32 && isset(self::INT32_OPERATIONS[$op]);
        $class = $isInt32 ? self::INT32_OPERATIONS[$op] : self::FLOAT64_OPERATIONS[$op];
        $this->set($target, $this->add($isInt32
            ? new $class($this->getInt32($left), $this->getInt32($right))
            : new $class($this->getFloat64($left), $this->getFloat64($right))));
    }

    private function visitBitwise(int $op, int $target, ValueNode $left, ValueNode $right): void
    {
        $isInt32 = $this->hasInt32Feedback();
        if ($isInt32 === null) {
            return;
        }
        $class = self::BITWISE_OPERATIONS[$op];
        $this->set($target, $this->add(new $class($this->getTruncatedInt32($left, $isInt32), $this->getTruncatedInt32($right, $isInt32))));
    }

    private function visitBitwiseNot(int $target, ValueNode $value): void
    {
        $isInt32 = $this->hasInt32Feedback();
        if ($isInt32 !== null) {
            $this->set($target, $this->add(new Int32BitwiseNot($this->getTruncatedInt32($value, $isInt32))));
        }
    }

    private function visitNegate(int $target, ValueNode $value): void
    {
        $isInt32 = $this->hasInt32Feedback();
        if ($isInt32 !== null) {
            $this->set($target, $this->add($isInt32
                ? new Int32NegateWithOverflow($this->getInt32($value))
                : new Float64Negate($this->getFloat64($value))));
        }
    }

    private function visitCompare(Operation $operation, int $target, ValueNode $left, ValueNode $right): ?ValueNode
    {
        $isInt32 = $this->hasInt32Feedback();
        if ($isInt32 === null) {
            return null;
        }
        $result = $this->add($isInt32
            ? new Int32Compare($operation, $this->getInt32($left), $this->getInt32($right))
            : new Float64Compare($operation, $this->getFloat64($left), $this->getFloat64($right)));
        $this->set($target, $result);

        return $result;
    }

    private function visitNotEqual(int $target, ValueNode $left, ValueNode $right): void
    {
        $result = $this->visitCompare(Operation::Equal, $target, $left, $right);
        if ($result !== null) {
            $this->set($target, $this->add(new LogicalNot($result)));
        }
    }

    private function visitNot(int $target, ValueNode $value): void
    {
        $isBoolean = NodeType::is($this->state->aspects->typeOf($value), NodeType::BOOLEAN);
        $this->set($target, $this->add(new LogicalNot($isBoolean ? $value : $this->add(new ToBoolean($value)))));
    }

    private function visitToNumber(int $target, ValueNode $value): void
    {
        if (!NodeType::is($this->state->aspects->typeOf($value), NodeType::NUMBER)) {
            $this->add(new CheckNumber($value));
            $this->state->aspects->narrowType($value, NodeType::NUMBER);
        }
        $this->set($target, $value);
    }

    /** @param list<ValueNode> $arguments */
    private function visitCall(int $target, ValueNode $callee, ValueNode $self, array $arguments): void
    {
        if (!$callee instanceof HeapConstant || $self !== $this->graph->undefined()) {
            throw new MaglevBailout('call without a known target');
        }
        $function = $callee->value;
        if (!$function instanceof ScriptFunction) {
            throw new MaglevBailout('call of a native function');
        }
        $handle = $this->info->dispatchHandleFor($function);
        $arity = $function->code->literal->parameterCount;
        $arguments = array_pad(array_slice($arguments, 0, $arity), $arity, $this->graph->undefined());
        $taggedArguments = array_map($this->tagged(...), $arguments);
        $live = $this->analysis->liveIn($this->pc + 1);
        unset($live[$target]);
        $frame = $this->deoptFrame($this->pc + 1, array_intersect_key($this->state->registers, $live), $target);
        $call = new CallKnownJSFunction($handle, new LazyDeoptInfo($frame, $function), $callee, $self, ...$taggedArguments);
        $this->set($target, $this->add($call));
        $inliningDepth = $this->callSite?->inliningDepth ?? 0;
        if (MaglevInliner::canInlineCall($function, $inliningDepth)) {
            $callSite = new MaglevCallSiteInfo($call, $arguments, clone $this->state->aspects, $inliningDepth + 1);
            $this->graph->inlineableCalls->insert($callSite, -$callSite->bytecodeSize());
        }
    }

    private function visitReturn(ValueNode $value): void
    {
        if ($this->callSite === null) {
            $this->finishBlock(new ReturnNode($this->tagged($value)));
            return;
        }
        $this->set($this->returnRegister(), $value);
        $this->jumpTo($this->exitOffset);
    }

    private function visitJumpLoop(int $target): void
    {
        if ($target < $this->entryPoint) {
            $this->deoptimize(DeoptimizeReason::OSREarlyExit);
            return;
        }
        if ($target === $this->peelingLoop) {
            $this->peelingLoop = null;
            $this->pc = $target - 1;
            return;
        }
        $this->add(new ReduceInterruptBudget());
        if (!$this->info->isSpecialized) {
            $this->add(new CheckHandlePressure());
        }
        foreach ($this->loopPhis[$target] as $register => $phi) {
            $phi->inputs[] = new Input($this->tagged($this->get($register)));
        }
        $header = $this->openLoops[$target];
        unset($this->openLoops[$target]);
        $jump = new JumpLoop();
        $jump->target = $header;
        $jump->predecessorIndex = count($header->predecessors);
        $header->predecessors[] = $this->block;
        $this->finishBlock($jump);
    }

    private function jumpTo(int $target): void
    {
        $this->pendingEdges[$target][] = Edge::jump($this->block, $this->state);
        $this->block = null;
    }

    private function branch(BranchControlNode $control, int $ifTrue, int $ifFalse): void
    {
        $this->pendingEdges[$ifTrue][] = Edge::branch($this->block, $this->state, true);
        $this->pendingEdges[$ifFalse][] = Edge::branch($this->block, clone $this->state, false);
        $this->finishBlock($control);
    }

    private function branchIfToBoolean(ValueNode $value, int $ifTrue, int $ifFalse): void
    {
        while ($value instanceof LogicalNot) {
            [$ifTrue, $ifFalse, $value] = [$ifFalse, $ifTrue, $value->input()];
        }
        if ($value instanceof Constant) {
            $this->jumpTo(Conversions::truthy($value->value) ? $ifTrue : $ifFalse);
            return;
        }
        $this->branch(match (true) {
            $value instanceof TaggedEqual => new BranchIfRootConstant($value->bits, $value->input()),
            $value instanceof Int32Compare => new BranchIfInt32Compare($value->operation, $value->input(), $value->input(1)),
            $value instanceof Float64Compare => new BranchIfFloat64Compare($value->operation, $value->input(), $value->input(1)),
            NodeType::is($this->state->aspects->typeOf($value), NodeType::BOOLEAN) => new BranchIfRootConstant(TaggedValue::TRUE, $value),
            default => new BranchIfToBooleanTrue($value),
        }, $ifTrue, $ifFalse);
    }

    private function branchIfNullish(ValueNode $value, int $ifTrue, int $ifFalse): void
    {
        $type = $this->state->aspects->typeOf($value);
        if (($type & NodeType::NULLISH) === 0) {
            $this->jumpTo($ifFalse);
        } elseif (NodeType::is($type, NodeType::NULLISH)) {
            $this->jumpTo($ifTrue);
        } else {
            $this->branch(new BranchIfUndefinedOrNull($value), $ifTrue, $ifFalse);
        }
    }

    private function branchIfDefined(ValueNode $value, int $ifTrue, int $ifFalse): void
    {
        if (($this->state->aspects->typeOf($value) & NodeType::NULLISH) === 0) {
            $this->jumpTo($ifTrue);
        } elseif ($value instanceof Constant) {
            $this->jumpTo($value->value === null ? $ifFalse : $ifTrue);
        } else {
            $this->branch(new BranchIfRootConstant(TaggedValue::UNDEFINED, $value), $ifFalse, $ifTrue);
        }
    }

    private function tagged(ValueNode $value): ValueNode
    {
        return $this->getTagged($value, $this->state->aspects, $this->block);
    }

    private function getTagged(ValueNode $value, KnownNodeAspects $aspects, BasicBlock $block): ValueNode
    {
        if ($value->isTagged()) {
            return $value;
        }
        if ($value instanceof Constant) {
            return $this->graph->constantAs($value, ValueRepresentation::Tagged);
        }

        return $aspects->taggedAlternatives[$value->key] ??= $block->nodes[] = match ($value->representation()) {
            ValueRepresentation::Int32 => new Int32ToNumber($value),
            ValueRepresentation::Uint32 => new Uint32ToNumber($value),
            ValueRepresentation::Float64 => new Float64ToTagged($value),
        };
    }

    private function getInt32(ValueNode $value): ValueNode
    {
        $value->recordUseHint(UseRepresentation::INT32);
        if ($value->representation() === ValueRepresentation::Int32) {
            return $value;
        }
        $constant = $value instanceof Constant ? $this->graph->constantAs($value, ValueRepresentation::Int32) : null;
        if ($constant !== null) {
            return $constant;
        }
        $aspects = $this->state->aspects;
        $isSmi = !$value instanceof Phi && NodeType::is($aspects->typeOf($value), NodeType::SMI);
        $int32 = $aspects->int32Alternatives[$value->key] ??= $this->add(match ($value->representation()) {
            ValueRepresentation::Uint32 => new CheckedUint32ToInt32($value),
            ValueRepresentation::Float64 => new CheckedFloat64ToInt32($value),
            default => $isSmi ? new UnsafeSmiUntag($value) : new CheckedSmiUntag($value),
        });
        if ($value->isTagged()) {
            $aspects->narrowType($value, NodeType::SMI);
        }

        return $int32;
    }

    private function getFloat64(ValueNode $value, int $useHint = UseRepresentation::FLOAT64): ValueNode
    {
        $value->recordUseHint($useHint);
        if ($value->representation() === ValueRepresentation::Float64) {
            return $value;
        }
        $constant = $value instanceof Constant ? $this->graph->constantAs($value, ValueRepresentation::Float64) : null;
        if ($constant !== null) {
            return $constant;
        }
        $aspects = $this->state->aspects;
        $key = $value->key;
        $float64 = $aspects->float64Alternatives[$key] ??= $this->add($this->float64Conversion($value, $aspects->int32Alternatives[$key] ?? null));
        if ($value->isTagged()) {
            $aspects->narrowType($value, NodeType::NUMBER);
        }

        return $float64;
    }

    private function float64Conversion(ValueNode $value, ?ValueNode $int32): ValueNode
    {
        return match (true) {
            $int32 !== null => new ChangeInt32ToFloat64($int32),
            $value->representation() === ValueRepresentation::Int32 => new ChangeInt32ToFloat64($value),
            $value->representation() === ValueRepresentation::Uint32 => new ChangeUint32ToFloat64($value),
            NodeType::is($this->state->aspects->typeOf($value), NodeType::NUMBER) => new UnsafeNumberToFloat64($value),
            default => new CheckedNumberToFloat64($value),
        };
    }

    private function getTruncatedInt32(ValueNode $value, bool $assumesSmi): ValueNode
    {
        $value->recordUseHint(UseRepresentation::TRUNCATED_INT32);
        if ($value->representation() === ValueRepresentation::Int32) {
            return $value;
        }
        if ($value->representation() === ValueRepresentation::Uint32) {
            return $this->add(new BitcastUint32ToInt32($value));
        }
        if ($value->isTagged() && ($assumesSmi || $value instanceof SmiConstant)) {
            return $this->getInt32($value);
        }
        $aspects = $this->state->aspects;
        $key = $value->key;

        return $aspects->int32Alternatives[$key] ?? $aspects->truncatedAlternatives[$key]
            ??= $this->add(new TruncateFloat64ToInt32($this->getFloat64($value, UseRepresentation::TRUNCATED_INT32)));
    }
}
