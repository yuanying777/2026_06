// payroll2026.js
// 2026년 근로소득 간이세액표 기반 실수령액 계산기

const taxTable = require('./taxTable2026.json');

const TAX_TABLE_MIN_KEY = Math.min(...Object.keys(taxTable).map(Number));

function floor10(value) {
    return Math.floor(value / 10) * 10;
}

function getIncomeTax(monthlyPay, dependents = 1) {

    // 세액표 최솟값 미만 구간은 세금 0
    if (monthlyPay < TAX_TABLE_MIN_KEY) return 0;

    const dep = Math.max(
        1,
        Math.min(Number(dependents) || 1, 11)
    );

    const key =
        Math.round(monthlyPay / 10000) * 10000;

    if (
        taxTable[key] &&
        taxTable[key][dep] !== undefined
    ) {
        return taxTable[key][dep];
    }

    const keys = Object.keys(taxTable)
        .map(Number)
        .sort((a, b) => a - b);

    let nearest = keys[0];

    for (const k of keys) {
        if (k <= monthlyPay) {
            nearest = k;
        }
    }

    if (
        taxTable[nearest] &&
        taxTable[nearest][dep] !== undefined
    ) {
        return taxTable[nearest][dep];
    }

    return 0;
}

function calculateNetPay2026(
    grossPay,
    dependents = 1,
    taxFree = 0
) {

    grossPay = Number(grossPay) || 0;
    taxFree = Number(taxFree) || 0;

    const taxablePay =
        Math.max(
            0,
            grossPay - taxFree
        );

    // -----------------------------
    // 국민연금
    // -----------------------------
    const pensionBase =
        Math.max(
            390000,
            Math.min(
                taxablePay,
                6370000
            )
        );

    const nationalPension =
        taxablePay > 0
            ? floor10(
                pensionBase * 0.0475
            )
            : 0;

    // -----------------------------
    // 건강보험
    // -----------------------------
    const HEALTH_RATE = 0.03595;

    const healthInsurance =
        floor10(
            taxablePay *
            HEALTH_RATE
        );

    // -----------------------------
    // 장기요양보험
    // -----------------------------
    const LONG_TERM_RATE = 0.1314;

    const longTermCare =
        floor10(
            healthInsurance *
            LONG_TERM_RATE
        );

    // -----------------------------
    // 고용보험
    // -----------------------------
    const EMPLOYMENT_RATE = 0.009;

    const employmentInsurance =
        floor10(
            taxablePay *
            EMPLOYMENT_RATE
        );

    // -----------------------------
    // 근로소득세
    // -----------------------------
    const incomeTax =
        getIncomeTax(
            taxablePay,
            dependents
        );

    // -----------------------------
    // 지방소득세
    // -----------------------------
    const localIncomeTax =
        floor10(
            incomeTax * 0.1
        );

    // -----------------------------
    // 총 공제
    // -----------------------------
    const totalDeduction =
        nationalPension +
        healthInsurance +
        longTermCare +
        employmentInsurance +
        incomeTax +
        localIncomeTax;

    // -----------------------------
    // 실수령액
    // -----------------------------
    const netPay =
        grossPay -
        totalDeduction;

    const netRatio =
        grossPay > 0
            ? (
                netPay /
                grossPay *
                100
            ).toFixed(2) + '%'
            : '0%';

    return {

        grossPay,

        taxFree,

        taxablePay,

        dependents,

        deductions: {

            pension:
                nationalPension,

            health:
                healthInsurance,

            longTermCare:
                longTermCare,

            employment:
                employmentInsurance,

            incomeTax:
                incomeTax,

            localIncomeTax:
                localIncomeTax
        },

        totalDeduction,

        netPay,

        netRatio
    };
}

module.exports = {
    calculateNetPay2026
};
