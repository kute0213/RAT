<?php
declare(strict_types=1);

namespace Bridge;

/**
 * 业务异常：统一映射到协议错误码。
 */
class ApiException extends \RuntimeException
{
    public const PARAM_ERROR   = 4001;
    public const AUTH_FAILED   = 4002;
    public const SIGN_INVALID  = 4003;
    public const RATE_LIMITED  = 4004;
    public const NOT_FOUND     = 4040;
    public const INTERNAL      = 5000;
    public const NOT_INSTALLED = 9001;
    public const INSTALLED     = 9002;

    public function __construct(int $code, string $message, public int $http = 400)
    {
        parent::__construct($message, $code);
    }

    public static function param(string $message = 'invalid parameter'): self
    {
        return new self(self::PARAM_ERROR, $message, 400);
    }

    public static function auth(string $message = 'authentication failed'): self
    {
        return new self(self::AUTH_FAILED, $message, 401);
    }

    public static function notFound(string $message = 'resource not found'): self
    {
        return new self(self::NOT_FOUND, $message, 404);
    }

    public static function internal(string $message = 'internal server error'): self
    {
        return new self(self::INTERNAL, $message, 500);
    }
}
