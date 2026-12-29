"""Run with Python 3, PyYAML and jsonschema (OpenAPI 3.1 schemas)."""
from pathlib import Path
import yaml
from jsonschema import Draft202012Validator

doc = yaml.safe_load((Path(__file__).resolve().parents[1] / "docs/api-v1.yaml").read_text())
path = doc["paths"]["/forms/{formId}/enquiry-publication"]
settings = path["put"]["requestBody"]["content"]["application/json"]["schema"]
config = path["get"]["responses"]["200"]["content"]["application/json"]["schema"]["properties"]["publication"]["anyOf"][0]["properties"]["config"]
public = doc["paths"]["/public-enquiries/{workspace}/{slug}"]["get"]["responses"]["200"]["content"]["application/json"]["schema"]
base = dict(version_id=1, fields=["name", "email"], mapping=dict(name="name", email="email"), consent_text="I agree to be contacted.")
body = dict(base, revision=0, slug="course-enquiry", enabled=True)
faq = dict(question="How do I apply?", answer="Contact admissions.")
assistant = dict(enabled=True, faqs=[faq])

def valid(schema, instance):
    Draft202012Validator.check_schema(schema)
    assert Draft202012Validator(schema).is_valid(instance), instance

def invalid(schema, instance):
    assert not Draft202012Validator(schema).is_valid(instance), instance

valid(settings, body)
valid(config, base)
valid(settings, dict(body, assistant=assistant))
valid(config, dict(base, assistant=assistant))
valid(settings, dict(body, assistant=dict(enabled=False, faqs=[])))
for bad in (
    dict(enabled=True, faqs=[]), dict(enabled=1, faqs=[faq]),
    dict(enabled=True, faqs=[faq]*21),
    dict(enabled=True, faqs=[dict(faq, internal="private")]),
    dict(enabled=True, faqs=[dict(question="x"*181, answer="yes")]),
    dict(enabled=True, faqs=[dict(question="x", answer="y"*1001)]),
    dict(enabled=True, faqs=[faq], tenant_id=2),
):
    invalid(settings, dict(body, assistant=bad))
    invalid(config, dict(base, assistant=bad))
assert "assistant" not in settings["required"] and "assistant" not in config["required"]
assert "assistant_faqs" not in public["required"]
assert "assistant" not in public["properties"]
public_faqs = public["properties"]["assistant_faqs"]
valid(public_faqs, [])
valid(public_faqs, [faq])
invalid(public_faqs, [dict(faq, internal="private")])
invalid(public_faqs, [faq]*21)
print("Admissions assistant OpenAPI contract checks passed.")
