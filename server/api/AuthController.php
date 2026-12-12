<?php
declare(strict_types=1);

namespace Bridge\Api;

use Bridge\Auth;
use Bridge\Controller;
use Bridge\Request;

/**
 * 管理员认证。
 */
final class AuthController extends Controller
{
    /** POST /api/auth/login */
    public function login(Request $req, array $params): array
    {
        $username = trim($req->str('username'));
        $password = $req->str('password');

        if ($username === '' || $password === '') {
            throw \Bridge\ApiException::param('用户名与密码不能为空');
        }

        return Auth::login($username, $password);
    }

    /** POST /api/auth/logout */
    public function logout(Request $req, array $params): array
    {
        // JWT 无状态，客户端丢弃令牌即可
        return ['logged_out' => true];
    }

    /** GET /api/auth/me */
    public function me(Request $req, array $params): array
    {
        $admin = $req->attr('admin', []);
        return [
            'username' => $admin['username'] ?? '',
            'id'       => (int) ($admin['id'] ?? 0),
        ];
    }

    /** PUT /api/auth/password */
    public function password(Request $req, array $params): array
    {
        $admin = $req->attr('admin', []);
        $username = (string) ($admin['username'] ?? '');

        $old = $req->str('old_password');
        $new = $req->str('new_password');

        if ($old === '' || $new === '') {
            throw \Bridge\ApiException::param('原密码与新密码均不能为空');
        }

        Auth::changePassword($username, $old, $new);
        return ['changed' => true];
    }
}
