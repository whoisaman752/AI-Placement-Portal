<?php
/**
 * Company Helper Functions for CollegeConnect
 */

if (!function_exists('getCompanyLogo')) {
    function getCompanyLogo($companyName) {
        if (empty($companyName)) return null;
        $norm = strtolower(trim($companyName));
        
        $map = [
            'tcs' => 'tcs.webp',
            'tata consultancy' => 'tcs.webp',
            'codemine' => 'codemine.png',
            'codearray' => 'codearray.png',
            'quantum phinance' => 'quantumphinance.png',
            'quantum' => 'quantumphinance.png',
            'arcon' => 'arcon.png',
            'servosys' => 'servosys.png',
            'hexaware' => 'hexaware.png',
            'vitaledge' => 'vitaledge.png',
            'dentsu' => 'dentsu.png',
            'protoco' => 'protoco.png',
            'newgen' => 'newgen.png',
            'selec' => 'selec.png',
            'codeyoung' => 'codeyoung.png',
            'zeus' => 'zeuslearning.svg',
            'rite' => 'ritetechnologies.png',
            'coderound' => 'coderound.png',
            'nowvertical' => 'nowvertical.png',
            'bizom' => 'bizom.png',
            'asian heart' => 'asianheart.png',
            'persevex' => 'persevex.png',
            'capgemini' => 'capgemini.png',
            'capgemeni' => 'capgemini.png',
            'excelr' => 'excelr.png',
            'amazon' => 'amazon.jpg',
            'infosys' => 'infosys.png',
            'accenture' => 'accenture.webp',
            'google' => 'google.png',
            'wipro' => 'wipro.png',
        ];

        foreach ($map as $key => $file) {
            if ($norm === $key || strpos($norm, $key) !== false || strpos($key, $norm) !== false) {
                $relPath = 'images/companies/' . $file;
                if (file_exists(__DIR__ . '/../' . $relPath)) {
                    return $relPath;
                }
            }
        }
        return null;
    }
}
