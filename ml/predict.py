from pathlib import Path
import joblib
model=joblib.load(Path(__file__).resolve().parent/'models'/'category_model.joblib')
while True:
 text=input('Expense description (blank to exit): ').strip()
 if not text: break
 probabilities=model.predict_proba([text])[0]
 i=probabilities.argmax()
 print('Suggested category:',model.classes_[i], '| Model probability:',round(float(probabilities[i]),3))
