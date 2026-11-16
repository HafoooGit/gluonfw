<?php
declare(strict_types=1);

namespace Tests\Fixtures;

use App\Core\Controller;
use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Response;
use App\Core\Session;

final class TestController extends Controller
{
    public function user(string $id): Response { return $this->json(['id' => $id]); }
    public function two(string $a, string $b): Response { return $this->json([$a, $b]); }
    public function dotted(string $x): Response { return $this->json(['x' => $x]); }

    public function badUtf8(): Response { return $this->json(['subject' => "Pr\xEDloha"]); }
    public function nan(): Response { return $this->json(['value' => NAN]); }

    public function redirectEvil(): Response { return $this->redirect('//evil.example/x'); }
    public function redirectSelf(): Response
    {
        return $this->redirect('http://' . $_SERVER['HTTP_HOST'] . '/fast');
    }

    public function boom(): Response { throw new \RuntimeException('secret dsn'); }
    public function denied(): Response { throw new HttpException(403, 'No <b>access</b>'); }
    public function boomAfterHeader(): Response
    {
        $this->response->header('Content-Disposition', 'attachment; filename="x"');
        throw new \RuntimeException('late');
    }
    public function brokenView(): Response { return $this->view($_ENV['TEST_VIEW'] ?? getenv('TEST_VIEW')); }

    public function fast(): Response { return $this->json(['fast' => true]); }
    public function slowLocked(): Response { usleep(1500000); return $this->json(['slow' => true]); }
    public function slowClosed(): Response
    {
        Session::close();
        usleep(1500000);
        return $this->json(['slow' => true]);
    }

    public function token(): Response { return $this->json(['token' => Csrf::token()]); }
    public function csrfPlain(): Response
    {
        Csrf::verify($this->request->post('_csrf'));
        return $this->json(['ok' => true]);
    }
    public function csrfRequest(): Response
    {
        Csrf::verifyRequest($this->request);
        return $this->json(['ok' => true]);
    }

    public function echoInput(): Response
    {
        return $this->json([
            'input'  => $this->request->input('a'),
            'json'   => $this->request->json(),
            'header' => $this->request->header('X-Custom'),
            'type'   => $this->request->header('content-type'),
        ]);
    }
    public function upload(): Response
    {
        $file = $this->request->file('doc');
        return $this->json(['name' => $file['name'] ?? null, 'size' => $file['size'] ?? null]);
    }

    public function download(): Response
    {
        return $this->response->file((string) getenv('TEST_FILE'), 'Príloha "1".bin');
    }
    public function missingFile(): Response { return $this->response->file('/nonexistent/file'); }

    public function sessionSet(): Response { Session::set('v', 'one'); return $this->json(['id' => session_id()]); }
    public function sessionGet(): Response { return $this->json(['v' => Session::get('v')]); }
    public function sessionClosedSet(): Response
    {
        Session::close();
        Session::set('v', 'after-close');
        return $this->json(['ok' => true]);
    }
    public function sessionRegenerate(): Response { Session::regenerate(); return $this->json(['id' => session_id()]); }
    public function sessionDestroy(): Response { Session::destroy(); return $this->json(['ok' => true]); }
}
