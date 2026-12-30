<?php

// The classes and functions of the .phem fixtures that the tests use, for PHPStan: phemc compiles
// the fixtures into the var/ of the test app, which PHPStan does not read.

namespace App\Ui\Redirect {
    final class RedirectSwitch
    {
        public static bool $on = false;
    }
}

namespace App\Ui\Ids {
    function PushedHint(): \Phem\Node
    {
        return new \Phem\Html('');
    }
}

namespace App\Ui\Head {
    function PushedTitle(): \Phem\Node
    {
        return new \Phem\Html('');
    }
}

namespace App\Ui\ChildErrors {
    final class LaterChildErrorPage
    {
    }
}
