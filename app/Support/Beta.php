<?php

namespace App\Support;

/**
 * One draw from a Beta distribution, which is what Thompson sampling needs and
 * PHP does not ship. Two Marsaglia-Tsang gamma draws; both shapes must be at
 * least 1, which a prior of at least one success and one failure guarantees.
 */
class Beta
{
    public static function sample(float $alpha, float $beta): float
    {
        $a = self::gamma($alpha);

        return $a / ($a + self::gamma($beta));
    }

    private static function gamma(float $shape): float
    {
        $d = max($shape, 1) - 1 / 3;
        $c = 1 / sqrt(9 * $d);

        while (true) {
            // Box-Muller for the normal draw.
            $x = sqrt(-2 * log(self::uniform())) * cos(2 * M_PI * self::uniform());
            $v = (1 + $c * $x) ** 3;

            if ($v > 0 && log(self::uniform()) < 0.5 * $x * $x + $d - $d * $v + $d * log($v)) {
                return $d * $v;
            }
        }
    }

    /**
     * In (0, 1]: never zero, which has no logarithm.
     */
    private static function uniform(): float
    {
        return random_int(1, PHP_INT_MAX) / PHP_INT_MAX;
    }
}
