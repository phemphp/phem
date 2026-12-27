<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\Twig;

use Phem\Manifest\ComponentKind;
use Phem\Manifest\Manifest;
use Twig\Error\SyntaxError;
use Twig\Node\Node;
use Twig\Token;
use Twig\TokenParser\AbstractTokenParser;

/**
 * `{% phem_component %}`: renders a component. phemc emits it for each component tag.
 *
 * The tag has a prefix because Symfony UX TwigComponent has a `component` tag, and Twig keeps
 * only the last parser of a tag.
 */
final class ComponentTokenParser extends AbstractTokenParser
{
    public function __construct(
        private readonly Manifest $manifest,
        private readonly LoopReads $loopReads = new LoopReads(),
    ) {
    }

    public function parse(Token $token): Node
    {
        $stream = $this->parser->getStream();
        $line = $token->getLine();
        $embed = null !== $stream->nextIf(Token::NAME_TYPE, 'embed');
        $fqcn = ltrim((string) $stream->expect(Token::STRING_TYPE)->getValue(), '\\');
        if (!str_starts_with($stream->getSourceContext()->getName(), '@'.Manifest::TEMPLATE_NAMESPACE.'/')) {
            $fqcn = $this->manifest->replacement($fqcn) ?? $fqcn;
        }

        $def = $this->manifest->component($fqcn)
            ?? throw new SyntaxError(\sprintf('Unknown component "%s". Run `phemc build` again.', $fqcn), $line, $stream->getSourceContext());

        $variables = null !== $stream->nextIf(Token::NAME_TYPE, 'with') ? $this->parser->parseExpression() : null;
        $key = null !== $stream->nextIf(Token::NAME_TYPE, 'key') ? $this->parser->parseExpression() : null;
        $stream->nextIf(Token::NAME_TYPE, 'only');
        $stream->expect(Token::BLOCK_END_TYPE);

        $kind = $def->kind->value;
        $template = ComponentKind::TemplateComponent === $def->kind ? Manifest::templateName((string) $def->template) : null;
        if (!$embed) {
            return new ComponentIncludeNode($fqcn, $kind, $template, $variables, $key, $line);
        }

        // Like `embed`: for a template component, the body is a child template of the component
        // template. For a function or class component, it has no parent.
        if (null !== $template) {
            $stream->injectTokens([
                new Token(Token::BLOCK_START_TYPE, '', $line),
                new Token(Token::NAME_TYPE, 'extends', $line),
                new Token(Token::STRING_TYPE, $template, $line),
                new Token(Token::BLOCK_END_TYPE, '', $line),
            ]);
        }

        $module = $this->parser->parse($stream, static fn (Token $t): bool => $t->test('endphem_component'), true);
        $this->parser->embedTemplate($module);
        $stream->expect(Token::BLOCK_END_TYPE);

        // The blocks of the body are the slots that the caller gives.
        $blocks = $module->getNode('blocks');
        $slots = array_map(strval(...), array_keys(iterator_to_array($blocks)));

        return new ComponentEmbedNode($fqcn, $kind, $stream->getSourceContext()->getName(), $module->getAttribute('index'), $slots, $variables, $key, $this->loopReads->in($blocks), $line);
    }

    public function getTag(): string
    {
        return 'phem_component';
    }
}
