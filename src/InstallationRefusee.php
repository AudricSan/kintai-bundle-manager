<?php

declare(strict_types=1);

namespace Kintai\BundleManager;

use RuntimeException;

/** L'archive ou le bundle est refusé : rien n'a été installé. */
final class InstallationRefusee extends RuntimeException {}
