// 50 personnes demandent la même suite au même instant, par le vrai formulaire. Lancé par tests/verifier-course.sh.
import http from 'k6/http';
import { sleep } from 'k6';
import { Counter } from 'k6/metrics';

const accepted = new Counter('acceptees');
const refused = new Counter('refusees');
const others = new Counter('autres');

const page = `${__ENV.SITE}/reserver/suite?arrivee=${__ENV.ARRIVEE}&depart=${__ENV.DEPART}&personnes=2`;

http.setResponseCallback(http.expectedStatuses(200, 303, 409));

export const options = {
    scenarios: { course: { executor: 'per-vu-iterations', vus: 50, iterations: 1, maxDuration: '30s' } },
    thresholds: {
        acceptees: ['count==1'],
        refusees: ['count==49'],
        autres: ['count==0'],
        'http_req_duration{demande:reservation}': ['max<5000'],
    },
};

export function setup() {
    return { start: Date.now() + 2000 };
}

export default function ({ start }) {
    const form = http.get(page);
    const token = form.status === 200 ? form.html().find('input[name="reservation[_token]"]').attr('value') : undefined;
    if (!token) {
        others.add(1);
        console.error(`formulaire absent, statut ${form.status}`);
        return;
    }

    // Toutes les pages sont prêtes : les 50 envois partent ensemble.
    sleep(Math.max(0, start - Date.now()) / 1000);

    const { status } = http.post(
        page,
        { 'reservation[nom]': `Personne ${__VU}`, 'reservation[_token]': token },
        { headers: { Origin: __ENV.SITE }, redirects: 0, tags: { demande: 'reservation' } },
    );
    (status === 303 ? accepted : status === 409 ? refused : others).add(1);
}

export function handleSummary({ metrics }) {
    const count = (name) => metrics[name]?.values.count ?? 0;
    const slowest = metrics['http_req_duration{demande:reservation}']?.values.max ?? 0;

    return {
        stdout: `${count('acceptees')} acceptée, ${count('refusees')} refus, ${count('autres')} autre, maximum ${Math.round(slowest)} ms\n`,
    };
}
