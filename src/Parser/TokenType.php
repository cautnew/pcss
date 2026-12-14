<?php

declare(strict_types=1);

namespace CN\PCSS\Parser;

/**
 * The kinds of token of CSS Syntax Module Level 3, plus comments.
 *
 * @see https://www.w3.org/TR/css-syntax-3/#tokenization
 */
enum TokenType: string
{
    case AtKeyword = 'AtKeyword';
    case BadString = 'BadString';
    case BadUrl = 'BadUrl';
    case Cdc = 'Cdc';
    case Cdo = 'Cdo';
    case CloseBrace = 'CloseBrace';
    case CloseBracket = 'CloseBracket';
    case CloseParen = 'CloseParen';
    case Colon = 'Colon';
    case Comma = 'Comma';
    case Comment = 'Comment';
    case Delim = 'Delim';
    case Dimension = 'Dimension';
    case FunctionName = 'FunctionName';
    case Hash = 'Hash';
    case Ident = 'Ident';
    case Number = 'Number';
    case OpenBrace = 'OpenBrace';
    case OpenBracket = 'OpenBracket';
    case OpenParen = 'OpenParen';
    case Percentage = 'Percentage';
    case QuotedString = 'QuotedString';
    case Semicolon = 'Semicolon';
    case Url = 'Url';
    case Whitespace = 'Whitespace';
}
